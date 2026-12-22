<?php

namespace Tests\Feature\Tahap11;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\TokenResetSandi;
use App\Models\User;
use App\Notifications\ResetSandiNotifikasi;
use App\Notifications\SandiDiubahNotifikasi;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 11: reset kata sandi lewat email. */
class ResetSandiTest extends TahapTujuhTestCase
{
    private function pengguna(string $username = 'budi', ?string $email = 'budi@contoh.ac.id'): User
    {
        $u = $this->akun('mahasiswa', $username);
        $u->update(['email' => $email]);

        return $u->fresh();
    }

    /** Minta reset lalu ambil token dari tautan pada email yang (palsu) terkirim. */
    private function mintaToken(string $username): string
    {
        $this->post(route('password.email'), ['username' => $username])->assertSessionHas('status');
        $url = null;
        Notification::assertSentOnDemand(ResetSandiNotifikasi::class, function ($n) use (&$url) {
            $url = $n->url;

            return true;
        });

        return basename($url);
    }

    private function baru(string $token, array $ganti = []): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('password.store'), $ganti + ['token' => $token, 'password' => 'BaruAman123', 'password_confirmation' => 'BaruAman123']);
    }

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
    }

    // ---------- Halaman ----------

    public function test_halaman_masuk_memuat_tautan_lupa_password(): void
    {
        $this->get(route('login'))->assertOk()->assertSee(route('password.request'), false)->assertSee('Lupa password?');
        $this->get(route('password.request'))->assertOk()->assertSee('Kirim Tautan Reset');
    }

    public function test_pengguna_yang_sudah_masuk_dialihkan_dari_halaman_lupa_password(): void
    {
        $this->actingAs($this->pengguna())->get(route('password.request'))->assertRedirect();
    }

    // ---------- Permintaan ----------

    public function test_permintaan_mengirim_email_ke_alamat_akun_dan_token_disimpan_sebagai_hash(): void
    {
        $u = $this->pengguna();

        $token = $this->mintaToken('budi');

        Notification::assertSentOnDemand(ResetSandiNotifikasi::class, fn ($n, $kanal, $penerima) => $penerima->routes['mail'] === 'budi@contoh.ac.id');
        $this->assertSame(64, strlen($token));
        $baris = TokenResetSandi::where('user_id', $u->id)->sole();
        $this->assertSame(hash('sha256', $token), $baris->token_hash);
        $this->assertNotSame($token, $baris->token_hash);
    }

    public function test_dosen_tanpa_email_akun_memakai_email_pada_data_dosen(): void
    {
        $u = $this->akun('dosen', 'dsn-reset');
        Dosen::create(['nama_lengkap' => 'Dosen Reset', 'nama_kunci' => 'dosen reset', 'user_id' => $u->id, 'email' => 'dosen@contoh.ac.id']);

        $this->mintaToken('dsn-reset');

        Notification::assertSentOnDemand(ResetSandiNotifikasi::class, fn ($n, $kanal, $penerima) => $penerima->routes['mail'] === 'dosen@contoh.ac.id');
    }

    public function test_respons_sama_untuk_akun_ada_dan_tidak_ada_dan_tanpa_email(): void
    {
        $this->pengguna('ada');
        $this->pengguna('tanpa-email', null);
        $this->pengguna('mati', 'mati@contoh.ac.id')->update(['is_aktif' => false]);

        $pesan = [];
        foreach (['ada', 'tidak-ada-sama-sekali', 'tanpa-email', 'mati'] as $nama) {
            $this->post(route('password.email'), ['username' => $nama])->assertRedirect()->assertSessionHas('status');
            $pesan[$nama] = session('status');
        }

        $this->assertCount(1, array_unique($pesan));
        Notification::assertSentOnDemandTimes(ResetSandiNotifikasi::class, 1);       // hanya akun "ada"
    }

    public function test_batas_permintaan_per_akun_per_jam(): void
    {
        $this->pengguna();
        config(['reset_sandi.maks_per_jam' => 2]);

        for ($i = 0; $i < 4; $i++) {
            $this->post(route('password.email'), ['username' => 'budi']);
        }

        Notification::assertSentOnDemandTimes(ResetSandiNotifikasi::class, 2);
    }

    public function test_permintaan_baru_membatalkan_tautan_sebelumnya(): void
    {
        $u = $this->pengguna();
        $lama = $this->mintaToken('budi');
        RateLimiter::clear('reset-sandi:' . $u->id);

        Notification::fake();
        $baru = $this->mintaToken('budi');

        $this->assertNotSame($lama, $baru);
        $this->assertSame(1, TokenResetSandi::where('user_id', $u->id)->count());
        $this->baru($lama)->assertRedirect(route('password.request'));
        $this->assertTrue(Hash::check('rahasia123', $u->fresh()->password));
    }

    public function test_username_wajib_diisi(): void
    {
        $this->post(route('password.email'), ['username' => ''])->assertSessionHasErrors('username');
    }

    // ---------- Tautan dan pengaturan ulang ----------

    public function test_tautan_valid_menampilkan_formulir_dan_tautan_asal_asalan_ditolak(): void
    {
        $this->pengguna();
        $token = $this->mintaToken('budi');

        $this->get(route('password.reset', $token))->assertOk()->assertSee('Simpan Password Baru')->assertSee('budi')->assertSee('no-referrer', false);
        $this->get(route('password.reset', str_repeat('a', 64)))->assertOk()->assertSee('tidak valid atau sudah kedaluwarsa')->assertDontSee('Simpan Password Baru');
        $this->get('/reset-sandi/pendek')->assertNotFound();
    }

    public function test_reset_berhasil_mengubah_sandi_menghabiskan_token_dan_mencatat(): void
    {
        $u = $this->pengguna();
        $u->update(['wajib_ganti_sandi' => true, 'remember_token' => 'lama']);
        $token = $this->mintaToken('budi');
        Notification::fake();

        $this->baru($token)->assertRedirect(route('login'))->assertSessionHas('status');

        $segar = $u->fresh();
        $this->assertTrue(Hash::check('BaruAman123', $segar->password));
        $this->assertFalse((bool) $segar->wajib_ganti_sandi);
        $this->assertNotSame('lama', $segar->remember_token);
        $this->assertSame(0, TokenResetSandi::where('user_id', $u->id)->count());
        Notification::assertSentOnDemand(SandiDiubahNotifikasi::class, fn ($n, $kanal, $penerima) => $penerima->routes['mail'] === 'budi@contoh.ac.id');
        $this->assertTrue(ActivityLog::where('user_id', $u->id)->where('deskripsi', 'like', '%Mengatur ulang kata sandi akun budi%')->exists());

        // Tautan sekali pakai
        $this->baru($token, ['password' => 'LainLagi456', 'password_confirmation' => 'LainLagi456'])->assertRedirect(route('password.request'));
        $this->assertTrue(Hash::check('BaruAman123', $u->fresh()->password));
    }

    public function test_dapat_masuk_dengan_sandi_baru_setelah_reset(): void
    {
        $this->pengguna();
        $token = $this->mintaToken('budi');
        $this->baru($token)->assertRedirect(route('login'));

        $this->post(route('login'), ['username' => 'budi', 'password' => 'rahasia123'])->assertSessionHasErrors();
        $this->post(route('login'), ['username' => 'budi', 'password' => 'BaruAman123'])->assertRedirect();
        $this->assertAuthenticated();
    }

    public function test_tautan_kedaluwarsa_ditolak(): void
    {
        $u = $this->pengguna();
        $token = $this->mintaToken('budi');

        $this->travel(61)->minutes();

        $this->get(route('password.reset', $token))->assertSee('tidak valid atau sudah kedaluwarsa');
        $this->baru($token)->assertRedirect(route('password.request'));
        $this->assertTrue(Hash::check('rahasia123', $u->fresh()->password));
    }

    public function test_sandi_lemah_atau_tidak_cocok_ditolak_dan_token_tetap_berlaku(): void
    {
        $u = $this->pengguna();
        $token = $this->mintaToken('budi');

        $this->baru($token, ['password' => 'pendek1', 'password_confirmation' => 'pendek1'])->assertSessionHasErrors('password');
        $this->baru($token, ['password' => 'hurufsajaa', 'password_confirmation' => 'hurufsajaa'])->assertSessionHasErrors('password');
        $this->baru($token, ['password' => 'AngkaBeda123', 'password_confirmation' => 'Beda123456'])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('rahasia123', $u->fresh()->password));
        $this->assertSame(1, TokenResetSandi::where('user_id', $u->id)->count());
        $this->baru($token)->assertRedirect(route('login'));
    }

    public function test_sandi_tidak_boleh_sama_dengan_username(): void
    {
        $this->pengguna('pengguna123');
        $token = $this->mintaToken('pengguna123');

        $this->baru($token, ['password' => 'pengguna123', 'password_confirmation' => 'pengguna123'])->assertSessionHasErrors('password');
    }

    public function test_akun_dinonaktifkan_setelah_token_terbit_tidak_dapat_reset(): void
    {
        $u = $this->pengguna();
        $token = $this->mintaToken('budi');
        $u->update(['is_aktif' => false]);

        $this->baru($token)->assertRedirect(route('password.request'));
        $this->assertTrue(Hash::check('rahasia123', $u->fresh()->password));
    }

    public function test_token_kedaluwarsa_dibersihkan_saat_ada_permintaan_baru(): void
    {
        $lain = $this->pengguna('lain', 'lain@contoh.ac.id');
        $this->mintaToken('lain');
        $this->travel(2)->hours();

        $this->post(route('password.email'), ['username' => 'tidak-ada']);

        $this->assertSame(0, TokenResetSandi::where('user_id', $lain->id)->count());
    }

    public function test_reset_berlaku_untuk_semua_peran_termasuk_pimpinan(): void
    {
        $p = $this->akun('pimpinan', 'pimpinan-reset');
        $p->update(['email' => 'dekan@contoh.ac.id', 'jabatan' => 'Dekan']);

        $token = $this->mintaToken('pimpinan-reset');
        $this->baru($token)->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('BaruAman123', $p->fresh()->password));
    }

    // ---------- Email ----------

    public function test_isi_email_memuat_tautan_dan_masa_berlaku(): void
    {
        $surat = (new ResetSandiNotifikasi('Budi', 'budi', 'https://contoh.test/reset-sandi/' . str_repeat('a', 64), 60))->toMail(new \stdClass);
        $teks = implode(' ', array_merge($surat->introLines, $surat->outroLines)) . ' ' . $surat->actionUrl;

        $this->assertSame('Atur ulang kata sandi akun Anda', $surat->subject);
        $this->assertStringContainsString('60 menit', $teks);
        $this->assertStringContainsString('/reset-sandi/' . str_repeat('a', 64), $teks);
    }

    public function test_tampilan_email_memakai_nama_sistem_bukan_laravel(): void
    {
        $surat = (new ResetSandiNotifikasi('Budi', 'budi', 'https://contoh.test/reset-sandi/' . str_repeat('a', 64), 60))->toMail(new \stdClass);
        $html = (string) $surat->render();

        $nama = \App\Services\PengaturanService::nilai('nama_aplikasi');
        $this->assertStringContainsString($nama, $html);
        $this->assertStringContainsString('Hormat kami', $html);
        $this->assertStringContainsString('tidak dapat diklik', $html);
        $this->assertStringNotContainsString('laravel.com/img', $html);
        $this->assertStringNotContainsString('Regards', $html);
        $this->assertSame($nama, $surat->from[1]);
    }

    public function test_logo_email_tidak_dipakai_untuk_alamat_lokal(): void
    {
        $this->assertNull(\App\Support\TataSurel::urlLogo());      // tanpa logo atau host lokal
    }

    public function test_perintah_uji_surel(): void
    {
        $this->artisan('surel:uji', ['alamat' => 'bukan-email'])->assertFailed();
        $this->artisan('surel:uji', ['alamat' => 'uji@contoh.ac.id'])->assertSuccessful();
    }
}
