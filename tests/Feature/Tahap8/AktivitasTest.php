<?php

namespace Tests\Feature\Tahap8;

use App\Models\ActivityLog;

class AktivitasTest extends TahapDelapanTestCase
{
    private function log(string $aksi, string $deskripsi, ?int $userId = null, ?string $waktu = null, ?array $lama = null, ?array $baru = null): ActivityLog
    {
        $a = ActivityLog::create(['user_id' => $userId, 'aksi' => $aksi, 'deskripsi' => $deskripsi, 'data_lama' => $lama, 'data_baru' => $baru, 'ip_address' => '127.0.0.1']);
        if ($waktu) {
            $a->forceFill(['created_at' => $waktu])->save();
        }

        return $a;
    }

    public function test_halaman_tampil_terbaru_dulu(): void
    {
        $this->log('tambah', 'Aktivitas Lama Uji', null, '2026-01-01 08:00:00');
        $this->log('ubah', 'Aktivitas Baru Uji', null, '2026-02-01 08:00:00');

        $this->actingAs($this->admin)->get(route('admin.aktivitas.index'))->assertOk()
            ->assertSeeInOrder(['Aktivitas Baru Uji', 'Aktivitas Lama Uji']);
    }

    public function test_filter_aksi_pengguna_kata_dan_tanggal(): void
    {
        $this->log('tambah', 'Tambah Alfa Uji', $this->admin->id, '2026-03-10 09:00:00');
        $this->log('hapus', 'Hapus Beta Uji', null, '2026-03-20 09:00:00');
        $this->log('ubah', 'Ubah Gamma Uji', $this->admin->id, '2026-04-05 09:00:00');
        $u = fn (array $p) => route('admin.aktivitas.index', $p);

        $this->actingAs($this->admin)->get($u(['aksi' => 'hapus']))->assertSee('Hapus Beta Uji')->assertDontSee('Tambah Alfa Uji');
        $this->actingAs($this->admin)->get($u(['user_id' => $this->admin->id]))->assertSee('Tambah Alfa Uji')->assertDontSee('Hapus Beta Uji');
        $this->actingAs($this->admin)->get($u(['q' => 'Gamma']))->assertSee('Ubah Gamma Uji')->assertDontSee('Tambah Alfa Uji');
        $this->actingAs($this->admin)->get($u(['dari' => '2026-03-15', 'sampai' => '2026-03-31']))->assertSee('Hapus Beta Uji')->assertDontSee('Tambah Alfa Uji')->assertDontSee('Ubah Gamma Uji');
    }

    public function test_rentang_tanggal_terbalik_ditolak(): void
    {
        $this->actingAs($this->admin)->get(route('admin.aktivitas.index', ['dari' => '2026-05-10', 'sampai' => '2026-05-01']))->assertSessionHasErrors('sampai');
    }

    public function test_paginasi_25_per_halaman(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->log('tambah', "Baris nomor $i uji", null, now()->subMinutes(100 - $i)->toDateTimeString());
        }

        $this->actingAs($this->admin)->get(route('admin.aktivitas.index'))->assertViewHas('daftar', fn ($d) => $d->perPage() === 25 && $d->total() >= 30 && $d->count() === 25);
    }

    public function test_perubahan_data_lama_dan_baru_dapat_dilihat(): void
    {
        $this->log('ubah', 'Ubah Ruangan Uji', null, null, ['ruangan_id' => 1], ['ruangan_id' => 2]);

        $this->actingAs($this->admin)->get(route('admin.aktivitas.index'))->assertSee('Lihat perubahan')->assertSee('ruangan_id', false);
    }

    public function test_isi_aktivitas_tidak_dapat_menyisipkan_html(): void
    {
        $this->log('ubah', '<script>alert(1)</script>', null);

        $this->actingAs($this->admin)->get(route('admin.aktivitas.index'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_hanya_admin(): void
    {
        $this->actingAs($this->akun('dosen', 'dosen-x'))->get(route('admin.aktivitas.index'))->assertForbidden();
        $this->actingAs($this->akun('mahasiswa', 'mhs-x'))->get(route('admin.aktivitas.index'))->assertForbidden();
        auth()->logout();
        $this->get(route('admin.aktivitas.index'))->assertRedirect('/login');
    }

    // ---------------- pencatatan login dan logout ----------------

    public function test_login_berhasil_tercatat(): void
    {
        $this->post('/login', ['username' => 'admin-uji', 'password' => 'rahasia123']);

        $login = ActivityLog::where('aksi', 'login')->sole();
        $this->assertSame($this->admin->id, $login->user_id);
        $this->assertStringContainsString('admin-uji', $login->deskripsi);
    }

    public function test_logout_tercatat(): void
    {
        $this->actingAs($this->admin)->post('/logout');

        $this->assertSame(1, ActivityLog::where('aksi', 'logout')->where('user_id', $this->admin->id)->count());
    }

    public function test_login_gagal_tercatat_tanpa_kata_sandi(): void
    {
        $this->post('/login', ['username' => 'tidak-ada', 'password' => 'KataSandiRahasia99']);

        $log = ActivityLog::where('aksi', 'login_gagal')->sole();
        $this->assertNull($log->user_id);
        $this->assertStringContainsString('tidak-ada', $log->deskripsi);
        $this->assertStringNotContainsString('KataSandiRahasia99', json_encode($log->toArray()));
    }

    public function test_login_gagal_pada_akun_yang_ada_mencatat_pengguna_dan_username_panjang_dipotong(): void
    {
        $this->post('/login', ['username' => 'admin-uji', 'password' => 'salah-total']);
        $this->assertSame(1, ActivityLog::where('aksi', 'login_gagal')->count());

        $this->post('/login', ['username' => str_repeat('x', 400), 'password' => 'salah-total']);
        $this->assertLessThanOrEqual(255, ActivityLog::where('aksi', 'login_gagal')->get()->max(fn ($a) => mb_strlen($a->deskripsi)));
    }
}
