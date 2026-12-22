<?php

namespace Tests\Feature\Tahap9;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Tahap8\TahapDelapanTestCase;

class WajibGantiSandiTest extends TahapDelapanTestCase
{
    private function dengan(array $atribut = []): User
    {
        [, $u] = $this->mahasiswaAkun($this->kA);
        $u->update(['username' => 'pengguna123'] + $atribut);

        return $u->fresh();
    }

    private function ganti(User $u, array $data)
    {
        return $this->actingAs($u)->put(route('password.update'), $data + ['current_password' => 'rahasia123', 'password' => 'BaruAman123', 'password_confirmation' => 'BaruAman123']);
    }

    // ---------------- penandaan ----------------

    public function test_akun_baru_buatan_admin_ditandai_wajib_ganti(): void
    {
        $this->actingAs($this->admin)->post(route('admin.dosen.store'), [
            'nama_lengkap' => 'Xuysoezo, S.Pd., M.T.', 'nidn' => '1234567890', 'status_verifikasi' => 'terverifikasi', 'buat_akun' => 1, 'password' => 'rahasia123',
        ]);
        $this->actingAs($this->admin)->post(route('admin.mahasiswa.store'), ['nim' => '2024001', 'nama' => 'Budi Uji', 'jenis_kelamin' => 'L', 'buat_akun' => 1, 'password' => 'rahasia123']);

        $this->assertTrue(User::where('username', '1234567890')->value('wajib_ganti_sandi') == true);
        $this->assertTrue(User::where('username', '2024001')->value('wajib_ganti_sandi') == true);
    }

    public function test_admin_mengatur_ulang_kata_sandi_menandai_dan_tanpa_kata_sandi_tidak_mengubah_tanda(): void
    {
        [$m, $akun] = $this->mahasiswaAkun($this->kA);

        $this->actingAs($this->admin)->put(route('admin.mahasiswa.update', $m), ['nim' => $m->nim, 'nama' => $m->nama, 'jenis_kelamin' => 'L']);
        $this->assertFalse((bool) $akun->fresh()->wajib_ganti_sandi);                  // tanpa sandi baru: tidak berubah

        $this->actingAs($this->admin)->put(route('admin.mahasiswa.update', $m), ['nim' => $m->nim, 'nama' => $m->nama, 'jenis_kelamin' => 'L', 'password' => 'SandiAdmin123']);
        $this->assertTrue((bool) $akun->fresh()->wajib_ganti_sandi);
        $this->assertTrue(Hash::check('SandiAdmin123', $akun->fresh()->password));
    }

    // ---------------- pembatasan ----------------

    public function test_pengguna_bertanda_hanya_boleh_profil_dan_keluar(): void
    {
        $u = $this->dengan(['wajib_ganti_sandi' => true]);

        $this->actingAs($u)->get(route('mahasiswa.dashboard'))->assertRedirect(route('profile.edit'))->assertSessionHas('error');
        $this->actingAs($u)->get(route('notifikasi.index'))->assertRedirect(route('profile.edit'));
        $this->actingAs($u)->post(route('notifikasi.baca-semua'))->assertRedirect(route('profile.edit'));
        $this->actingAs($u)->get(route('profile.edit'))->assertOk()->assertSee('Ganti password awal Anda');
        $this->actingAs($u)->post(route('logout'))->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_pengguna_tanpa_tanda_tidak_dibatasi_dan_admin_tidak_terkena(): void
    {
        $this->actingAs($this->dengan())->get(route('mahasiswa.dashboard'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
    }

    // ---------------- mengganti kata sandi ----------------

    public function test_mengganti_sandi_mencabut_tanda_dan_membuka_akses(): void
    {
        $u = $this->dengan(['wajib_ganti_sandi' => true]);

        $this->ganti($u, [])->assertRedirect(route('dashboard'))->assertSessionHas('status', 'password-updated');

        $u->refresh();
        $this->assertFalse((bool) $u->wajib_ganti_sandi);
        $this->assertTrue(Hash::check('BaruAman123', $u->password));
        $this->assertSame(1, ActivityLog::where('aksi', 'ubah')->where('deskripsi', 'like', 'Mengganti password%')->count());
        $this->actingAs($u)->get(route('mahasiswa.dashboard'))->assertOk();
    }

    public function test_ganti_sandi_biasa_tetap_di_halaman_yang_sama(): void
    {
        $u = $this->dengan();

        $this->actingAs($u)->from(route('profile.edit'))->put(route('password.update'), ['current_password' => 'rahasia123', 'password' => 'BaruAman123', 'password_confirmation' => 'BaruAman123'])
            ->assertRedirect(route('profile.edit'))->assertSessionHas('status', 'password-updated');
        $this->assertTrue(Hash::check('BaruAman123', $u->fresh()->password));
    }

    public function test_kata_sandi_baru_harus_memenuhi_aturan(): void
    {
        $u = $this->dengan(['wajib_ganti_sandi' => true]);
        $tolak = function (array $data, string $kolom) use ($u) {
            $this->ganti($u, $data)->assertSessionHasErrors($kolom, null, 'updatePassword');
            $this->assertTrue(Hash::check('rahasia123', $u->fresh()->password), 'Sandi tidak boleh berubah: ' . json_encode($data));
            $this->assertTrue((bool) $u->fresh()->wajib_ganti_sandi);
        };

        $tolak(['current_password' => 'salah-total'], 'current_password');
        $tolak(['current_password' => ''], 'current_password');
        $tolak(['password' => 'Ab1', 'password_confirmation' => 'Ab1'], 'password');                          // terlalu pendek
        $tolak(['password' => 'hanyahuruf', 'password_confirmation' => 'hanyahuruf'], 'password');             // tanpa angka
        $tolak(['password' => '1234567890', 'password_confirmation' => '1234567890'], 'password');             // tanpa huruf
        $tolak(['password' => 'rahasia123', 'password_confirmation' => 'rahasia123'], 'password');             // sama dengan yang lama
        $tolak(['password' => 'pengguna123', 'password_confirmation' => 'pengguna123'], 'password');           // sama dengan username
        $tolak(['password_confirmation' => 'BedaTotal123'], 'password');                                       // konfirmasi tidak cocok
    }
}
