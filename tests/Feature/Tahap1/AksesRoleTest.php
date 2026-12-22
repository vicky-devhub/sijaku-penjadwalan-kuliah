<?php

namespace Tests\Feature\Tahap1;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pengujian Tahap 1: autentikasi dan pembatasan akses berdasarkan role.
 * Berjalan di database pengujian (SQLite memori), tidak menyentuh MySQL/MariaDB Anda.
 */
class AksesRoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();   // tampilan dites tanpa perlu menjalankan npm run build
        $this->seed(RoleSeeder::class);
    }

    private function buatUser(string $role, string $username, bool $aktif = true): User
    {
        return User::create([
            'name'     => strtoupper($role) . ' UJI',
            'username' => $username,
            'password' => 'rahasia123',
            'role_id'  => Role::where('nama', $role)->value('id'),
            'is_aktif' => $aktif,
        ]);
    }

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get('/admin/dashboard')->assertRedirect('/login');
        $this->get('/dosen/dashboard')->assertRedirect('/login');
        $this->get('/mahasiswa/dashboard')->assertRedirect('/login');
    }

    public function test_halaman_login_tampil(): void
    {
        $this->get('/login')->assertOk()->assertSee('NIM / NIDN / Username');
    }

    public function test_login_admin_diarahkan_ke_dashboard_admin(): void
    {
        $this->buatUser('admin', 'admin1');

        $this->post('/login', ['username' => 'admin1', 'password' => 'rahasia123'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticated();
        $this->get('/dashboard')->assertRedirect(route('admin.dashboard'));
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_login_dengan_password_salah_ditolak(): void
    {
        $this->buatUser('dosen', '1234567890');

        $this->post('/login', ['username' => '1234567890', 'password' => 'salah'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_akun_nonaktif_tidak_bisa_login(): void
    {
        $this->buatUser('mahasiswa', '111111111', aktif: false);

        $this->post('/login', ['username' => '111111111', 'password' => 'rahasia123'])
            ->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_dosen_tidak_boleh_membuka_halaman_admin_dan_mahasiswa(): void
    {
        $dosen = $this->buatUser('dosen', '2222222222');

        $this->actingAs($dosen)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($dosen)->get('/mahasiswa/dashboard')->assertForbidden();
        $this->actingAs($dosen)->get('/dosen/dashboard')->assertOk();
    }

    public function test_mahasiswa_tidak_boleh_membuka_halaman_admin_dan_dosen(): void
    {
        $mhs = $this->buatUser('mahasiswa', '333333333');

        $this->actingAs($mhs)->get('/admin/dashboard')->assertForbidden();
        $this->actingAs($mhs)->get('/dosen/dashboard')->assertForbidden();
        $this->actingAs($mhs)->get('/mahasiswa/dashboard')->assertOk();
    }

    public function test_logout_mengakhiri_sesi(): void
    {
        $admin = $this->buatUser('admin', 'admin2');

        $this->actingAs($admin)->post('/logout')->assertRedirect('/');
        $this->assertGuest();
    }

    public function test_password_tersimpan_dalam_bentuk_hash(): void
    {
        $user = $this->buatUser('admin', 'admin3');

        $this->assertNotSame('rahasia123', $user->password);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
    }

    public function test_registrasi_publik_dinonaktifkan(): void
    {
        $this->get('/register')->assertNotFound();
    }
}
