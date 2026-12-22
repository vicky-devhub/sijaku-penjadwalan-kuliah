<?php

namespace Tests\Feature\Tahap9;

use App\Models\Mahasiswa;
use App\Models\Pengumuman;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tahap8\TahapDelapanTestCase;

class KeamananAksesTest extends TahapDelapanTestCase
{
    /** @return array<string,array{0:string,1:string}> nama rute => [metode, uri] untuk semua rute berawalan tertentu */
    private function rute(string $awalan): array
    {
        $hasil = [];
        foreach (Route::getRoutes()->getRoutes() as $r) {
            $nama = $r->getName() ?? '';
            if (! str_starts_with($nama, $awalan)) {
                continue;
            }
            $uri = preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => match ($m[1]) { 'jenis' => 'dosen', 'id' => str_starts_with($nama, 'notifikasi.') ? '00000000-0000-0000-0000-000000000000' : '1', default => '1' }, $r->uri());
            $hasil[$nama] = [collect($r->methods())->first(fn ($m) => $m !== 'HEAD'), '/' . $uri];
        }

        return $hasil;
    }

    private function semuaDitolak(string $awalan, $pengguna, int $status): void
    {
        $daftar = $this->rute($awalan);
        $this->assertNotEmpty($daftar, "Rute berawalan $awalan tidak ditemukan");

        foreach ($daftar as $nama => [$metode, $uri]) {
            $this->actingAs($pengguna);
            $r = $this->call($metode, $uri);
            $this->assertSame($status, $r->getStatusCode(), "$metode $uri ($nama) seharusnya $status");
        }
    }

    public function test_seluruh_rute_admin_ditolak_untuk_dosen_dan_mahasiswa(): void
    {
        $this->semuaDitolak('admin.', $this->akun('dosen', 'dosen-x'), 403);
        $this->semuaDitolak('admin.', $this->akun('mahasiswa', 'mhs-x'), 403);
    }

    public function test_seluruh_rute_dosen_dan_mahasiswa_ditolak_bagi_peran_lain(): void
    {
        $this->semuaDitolak('dosen.', $this->akun('mahasiswa', 'mhs-x'), 403);
        $this->semuaDitolak('dosen.', $this->admin, 403);
        $this->semuaDitolak('mahasiswa.', $this->akun('dosen', 'dosen-x'), 403);
        $this->semuaDitolak('mahasiswa.', $this->admin, 403);
    }

    public function test_tamu_dialihkan_ke_login_pada_semua_rute_berperan(): void
    {
        foreach (['admin.', 'dosen.', 'mahasiswa.', 'notifikasi.'] as $awalan) {
            foreach ($this->rute($awalan) as $nama => [$metode, $uri]) {
                $r = $this->call($metode, $uri);
                $this->assertSame(302, $r->getStatusCode(), "$metode $uri ($nama)");
                $this->assertStringEndsWith('/login', $r->headers->get('Location'), "$metode $uri ($nama)");
            }
        }
    }

    public function test_id_yang_tidak_ada_tidak_membocorkan_keberadaan_data(): void
    {
        $dosen = $this->akun('dosen', 'dosen-x');
        $ada = Mahasiswa::create(['nim' => '2024001', 'nama' => 'Ada Uji']);

        $this->actingAs($dosen)->get(route('admin.mahasiswa.show', $ada))->assertForbidden();
        $this->actingAs($dosen)->get('/admin/mahasiswa/987654')->assertForbidden();            // bukan 404
        $this->actingAs($this->admin)->get('/admin/mahasiswa/987654')->assertNotFound();      // admin tetap melihat 404 wajar
    }

    public function test_akun_nonaktif_dengan_sesi_terbuka_dikeluarkan(): void
    {
        $user = $this->akun('mahasiswa', 'mhs-nonaktif');
        $user->update(['is_aktif' => false]);

        $this->actingAs($user)->get(route('notifikasi.index'))->assertRedirect(route('login'))->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_header_keamanan_terpasang(): void
    {
        $r = $this->get('/login');

        $r->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')->assertHeader('Permissions-Policy');
        $r->assertHeaderMissing('Strict-Transport-Security');   // HTTP biasa tidak memakai HSTS
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertHeader('X-Frame-Options', 'SAMEORIGIN');
    }

    public function test_percobaan_login_dibatasi_setelah_lima_kali_gagal(): void
    {
        Event::fake([Lockout::class]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['username' => 'admin-uji', 'password' => 'salah-total']);
        }
        Event::assertNotDispatched(Lockout::class);

        $this->post('/login', ['username' => 'admin-uji', 'password' => 'rahasia123']);   // sandi benar pun ditolak saat terkunci
        Event::assertDispatched(Lockout::class);
        $this->assertGuest();
    }

    public function test_keluaran_halaman_di_escape_dari_html(): void
    {
        Mahasiswa::create(['nim' => '2024001', 'nama' => '<script>alert(1)</script>']);
        Pengumuman::create(['judul' => '<img src=x onerror=alert(1)>', 'isi' => 'Isi', 'jenis' => 'informasi', 'target' => 'semua', 'dipublikasikan_pada' => now()]);
        $this->sisip('<b>MK Tebal</b>', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');
        [, $uMhs] = $this->mahasiswaAkun($this->kA);

        $this->actingAs($this->admin)->get(route('admin.mahasiswa.index'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
        $this->actingAs($this->admin)->get(route('admin.jadwal.index'))->assertDontSee('<b>MK Tebal</b>', false);
        $this->actingAs($this->admin)->get(route('admin.pengumuman.index'))->assertDontSee('<img src=x', false);
        $this->actingAs($uMhs)->get(route('mahasiswa.pengumuman.index'))->assertDontSee('<img src=x', false);
    }

    public function test_berkas_unggahan_berbahaya_ditolak_dan_tidak_disimpan(): void
    {
        Storage::fake('local');
        $php = fn () => UploadedFile::fake()->createWithContent('shell.php', '<?php system($_GET["c"]);');

        $this->actingAs($this->admin)->post(route('admin.impor-ekspor.pratinjau'), ['berkas' => $php()])->assertSessionHasErrors('berkas');
        $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.pratinjau'), ['berkas' => $php(), 'duplikat' => 'lewati'])->assertSessionHasErrors('berkas');
        $this->actingAs($this->admin)->post(route('admin.impor-mahasiswa.pratinjau'), [
            'berkas' => UploadedFile::fake()->createWithContent('x.html', '<script>1</script>'), 'duplikat' => 'lewati',
        ])->assertSessionHasErrors('berkas');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_ekspor_menetralkan_rumus_spreadsheet(): void
    {
        $this->sisip('=HYPERLINK("http://jahat.example","klik")', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'draft');

        $r = $this->actingAs($this->admin)->get(route('admin.impor-ekspor.ekspor', ['jenis' => 'data', 'format' => 'csv']))->assertOk();
        $isi = file_get_contents($r->baseResponse->getFile()->getPathname());

        $this->assertStringContainsString("'=HYPERLINK", $isi);
        $this->assertStringNotContainsString(',=HYPERLINK', $isi);
        $this->assertStringNotContainsString('"=HYPERLINK', $isi);
    }
}
