<?php

namespace Tests\Feature\Tahap10C;

use App\Models\ActivityLog;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10C-1: peran pimpinan, akses, dashboard, dan pengelolaan akun oleh admin. */
class PimpinanAkunTest extends TahapTujuhTestCase
{
    private function pimpinan(string $username = 'wr1', bool $aktif = true, string $jabatan = 'Wakil Rektor Bidang Akademik'): User
    {
        $u = $this->akun('pimpinan', $username);
        $u->update(['is_aktif' => $aktif, 'jabatan' => $jabatan]);

        return $u;
    }

    private function data(array $ubah = []): array
    {
        return $ubah + ['name' => 'Dr. Wakil Rektor', 'jabatan' => 'Wakil Rektor Bidang Akademik', 'username' => 'wr1', 'email' => 'wr@contoh.ac.id', 'password' => 'sandiawal123', 'is_aktif' => 1];
    }

    // ---------- Peran dan akses ----------

    public function test_peran_pimpinan_tersedia(): void
    {
        $this->assertTrue(Role::where('nama', 'pimpinan')->exists());
    }

    public function test_pimpinan_diarahkan_ke_dashboard_pimpinan(): void
    {
        $this->actingAs($this->pimpinan())->get('/dashboard')->assertRedirect(route('pimpinan.dashboard'));
    }

    public function test_dashboard_menampilkan_nama_jabatan_dan_menu(): void
    {
        $this->actingAs($this->pimpinan())->get(route('pimpinan.dashboard'))->assertOk()
            ->assertSee('Dashboard Pimpinan')->assertSee('WR1')->assertSee('Wakil Rektor Bidang Akademik')
            ->assertSee('Rekap SKS Dosen')->assertSee('Jadwal Dosen')->assertSee('Kalender Jadwal')->assertSee('Saran');
    }

    public function test_dashboard_menghitung_jadwal_resmi_yang_dipublikasikan(): void
    {
        $this->sisip('MK Terbit', $this->dosen, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Draf', $this->dosen, $this->kB, 2, '07:30:00', '09:00:00', 'draft');

        $this->actingAs($this->pimpinan())->get(route('pimpinan.dashboard'))->assertOk()->assertViewHas('jadwal', 1)->assertViewHas('dosenMengajar', 1);
    }

    public function test_pimpinan_tidak_boleh_membuka_area_lain(): void
    {
        $this->actingAs($this->pimpinan());

        foreach (['admin.dashboard', 'admin.dosen.index', 'admin.rekap-sks.index', 'admin.pimpinan.index', 'dosen.dashboard', 'mahasiswa.dashboard'] as $rute) {
            $this->get(route($rute))->assertForbidden();
        }
    }

    public function test_peran_lain_tidak_boleh_membuka_dashboard_pimpinan(): void
    {
        foreach ([$this->admin, $this->akun('dosen', 'd-uji'), $this->akun('mahasiswa', 'm-uji')] as $u) {
            $this->actingAs($u)->get(route('pimpinan.dashboard'))->assertForbidden();
        }
    }

    public function test_akun_nonaktif_ditolak(): void
    {
        $this->actingAs($this->pimpinan('wr-nonaktif', false))->get(route('pimpinan.dashboard'))->assertForbidden();
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $this->get(route('pimpinan.dashboard'))->assertRedirect('/login');
    }

    public function test_pimpinan_dengan_sandi_wajib_ganti_diarahkan_ke_profil(): void
    {
        $u = $this->pimpinan();
        $u->update(['wajib_ganti_sandi' => true]);

        $this->actingAs($u)->get(route('pimpinan.dashboard'))->assertRedirect(route('profile.edit'));
    }

    public function test_menu_pimpinan_tidak_memuat_menu_admin(): void
    {
        $this->actingAs($this->pimpinan())->get(route('pimpinan.dashboard'))->assertOk()
            ->assertDontSee('Data Dosen')->assertDontSee('Penjadwalan Otomatis')->assertDontSee('Akun Pimpinan');
    }

    // ---------- Kelola akun oleh admin ----------

    public function test_admin_melihat_daftar_akun_pimpinan_dan_menu(): void
    {
        $this->pimpinan('wr1');
        $this->pimpinan('dekan1', true, 'Dekan');
        $this->akun('dosen', 'bukan-pimpinan');

        $this->actingAs($this->admin)->get(route('admin.pimpinan.index'))->assertOk()
            ->assertSee('Akun Pimpinan')->assertSee('wr1')->assertSee('dekan1')->assertDontSee('bukan-pimpinan');
    }

    public function test_pencarian_dan_filter_status(): void
    {
        $this->pimpinan('wr1');
        $this->pimpinan('dekan-mati', false, 'Dekan');
        $this->actingAs($this->admin);

        $this->get(route('admin.pimpinan.index', ['q' => 'Dekan']))->assertOk()->assertSee('dekan-mati')->assertDontSee('wr1');
        $this->get(route('admin.pimpinan.index', ['aktif' => '1']))->assertOk()->assertSee('wr1')->assertDontSee('dekan-mati');
    }

    public function test_admin_menambah_akun_dengan_sandi_ter_hash_dan_wajib_ganti(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pimpinan.store'), $this->data())->assertRedirect(route('admin.pimpinan.index'));

        $u = User::where('username', 'wr1')->firstOrFail();
        $this->assertTrue($u->hasRole('pimpinan'));
        $this->assertSame('Wakil Rektor Bidang Akademik', $u->jabatan);
        $this->assertTrue($u->is_aktif);
        $this->assertTrue($u->wajib_ganti_sandi);
        $this->assertNotSame('sandiawal123', $u->password);
        $this->assertTrue(Hash::check('sandiawal123', $u->password));
        $this->assertTrue(ActivityLog::where('aksi', 'tambah')->where('deskripsi', 'like', 'Menambah akun pimpinan%')->exists());
    }

    public function test_validasi_tambah_akun(): void
    {
        $this->pimpinan('wr1');
        $this->actingAs($this->admin);

        $this->post(route('admin.pimpinan.store'), $this->data(['username' => 'wr1']))->assertSessionHasErrors('username');   // sudah dipakai
        $this->post(route('admin.pimpinan.store'), $this->data(['username' => 'a b']))->assertSessionHasErrors('username');   // bukan alpha_dash
        $this->post(route('admin.pimpinan.store'), $this->data(['username' => 'baru', 'password' => 'pendek']))->assertSessionHasErrors('password');
        $this->post(route('admin.pimpinan.store'), $this->data(['username' => 'baru2', 'password' => '']))->assertSessionHasErrors('password');
        $this->post(route('admin.pimpinan.store'), $this->data(['username' => 'baru3', 'jabatan' => '']))->assertSessionHasErrors('jabatan');
        $this->post(route('admin.pimpinan.store'), $this->data(['username' => 'baru4', 'email' => 'bukan-email']))->assertSessionHasErrors('email');
    }

    public function test_admin_mengubah_akun_tanpa_mengganti_sandi_bila_dikosongkan(): void
    {
        $u = $this->pimpinan('wr1');
        $hashLama = $u->password;

        $this->actingAs($this->admin)->put(route('admin.pimpinan.update', $u), $this->data(['name' => 'Nama Baru', 'username' => 'wr1', 'password' => '']))->assertRedirect(route('admin.pimpinan.index'));

        $u->refresh();
        $this->assertSame('Nama Baru', $u->name);
        $this->assertSame($hashLama, $u->password);
        $this->assertFalse((bool) $u->wajib_ganti_sandi);
    }

    public function test_admin_mengatur_ulang_sandi_membuat_pengguna_wajib_menggantinya(): void
    {
        $u = $this->pimpinan('wr1');

        $this->actingAs($this->admin)->put(route('admin.pimpinan.update', $u), $this->data(['username' => 'wr1', 'password' => 'sandibaru999']))->assertRedirect();

        $u->refresh();
        $this->assertTrue(Hash::check('sandibaru999', $u->password));
        $this->assertTrue($u->wajib_ganti_sandi);
    }

    public function test_admin_menonaktifkan_akun(): void
    {
        $u = $this->pimpinan('wr1');

        $this->actingAs($this->admin)->put(route('admin.pimpinan.update', $u), $this->data(['username' => 'wr1', 'password' => '', 'is_aktif' => 0]));

        $this->assertFalse($u->fresh()->is_aktif);
    }

    public function test_admin_menghapus_akun(): void
    {
        $u = $this->pimpinan('wr1');

        $this->actingAs($this->admin)->delete(route('admin.pimpinan.destroy', $u))->assertRedirect(route('admin.pimpinan.index'));

        $this->assertNull(User::find($u->id));
    }

    public function test_rute_pimpinan_tidak_dapat_dipakai_untuk_akun_peran_lain(): void
    {
        $this->actingAs($this->admin);
        $dosen = $this->akun('dosen', 'dosen-uji');

        $this->get(route('admin.pimpinan.edit', $dosen))->assertNotFound();
        $this->put(route('admin.pimpinan.update', $dosen), $this->data(['username' => 'dosen-uji']))->assertNotFound();
        $this->delete(route('admin.pimpinan.destroy', $dosen))->assertNotFound();
        $this->delete(route('admin.pimpinan.destroy', $this->admin))->assertNotFound();
        $this->assertNotNull(User::find($dosen->id));
        $this->assertNotNull(User::find($this->admin->id));
    }

    public function test_hanya_admin_boleh_mengelola_akun_pimpinan(): void
    {
        $u = $this->pimpinan('wr1');

        foreach ([$this->akun('dosen', 'd2'), $this->akun('mahasiswa', 'm2'), $this->pimpinan('dekan2', true, 'Dekan')] as $pelaku) {
            $this->actingAs($pelaku);
            $this->get(route('admin.pimpinan.index'))->assertForbidden();
            $this->post(route('admin.pimpinan.store'), $this->data(['username' => 'x']))->assertForbidden();
            $this->put(route('admin.pimpinan.update', $u), $this->data())->assertForbidden();
            $this->delete(route('admin.pimpinan.destroy', $u))->assertForbidden();
        }
        $this->assertNotNull(User::find($u->id));
    }

    public function test_pimpinan_baru_dapat_masuk_lewat_halaman_login(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pimpinan.store'), $this->data(['username' => 'wr-login']));
        auth()->logout();

        $this->post('/login', ['username' => 'wr-login', 'password' => 'sandiawal123'])->assertRedirect();
        $this->assertAuthenticated();
    }
}
