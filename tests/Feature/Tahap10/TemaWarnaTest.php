<?php

namespace Tests\Feature\Tahap10;

use App\Models\ActivityLog;
use App\Models\KonfigurasiPenjadwalan;
use App\Services\PengaturanService;
use Illuminate\Support\Facades\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Feature\Tahap8\TahapDelapanTestCase;

/** Warna tema (utama dan aksen) yang mengatur seluruh halaman, dan panel masuk yang mengikutinya. */
class TemaWarnaTest extends TahapDelapanTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        PengaturanService::lupakan();
    }

    /** Seluruh kolom halaman Identitas seperti yang dikirim formulirnya. */
    private function kirim(array $ubah = [])
    {
        $isi = array_replace([
            'nama_aplikasi' => 'Sistem Informasi Penjadwalan Mata Kuliah', 'nama_singkat_aplikasi' => 'SI Penjadwalan Kuliah', 'singkatan_institusi' => 'UNCP',
            'warna_utama' => '#0B2A5B', 'warna_aksen' => '#C9A227', 'warna_login' => '', 'overlay_login' => 45,
        ], $ubah);

        return $this->actingAs($this->admin)->from(route('admin.pengaturan.bagian', 'identitas'))->put(route('admin.pengaturan.update', 'identitas'), $isi);
    }

    private function tersimpan(string $kunci): ?string
    {
        return KonfigurasiPenjadwalan::nilai($kunci);
    }

    public function test_bawaan_sama_dengan_tampilan_sebelumnya(): void
    {
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('--tema-utama:#0B2A5B', false)->assertSee('--tema-aksen:#C9A227', false)->assertSee('--tema-utama-hover:#2D4872', false)
            ->assertSee('bg-[color:var(--tema-utama)]', false);                                   // sidebar membaca variabel, bukan hex tertanam
        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('--tema-utama:#0B2A5B', false)->assertSee('background-color: #0B2A5B', false);
    }

    public function test_warna_diubah_berlaku_di_semua_halaman_dan_tercatat(): void
    {
        $this->kirim(['warna_utama' => '#14532d', 'warna_aksen' => '#d4a72c'])->assertSessionHasNoErrors();

        $this->assertSame('#14532D', $this->tersimpan('warna_utama'));            // disimpan huruf besar
        $this->assertSame('#D4A72C', $this->tersimpan('warna_aksen'));
        $this->assertStringContainsString('Warna utama', ActivityLog::where('deskripsi', 'like', 'Mengubah pengaturan:%')->value('deskripsi'));

        foreach ([route('admin.dashboard'), route('profile.edit'), route('admin.pengaturan.bagian', 'jadwal'), route('admin.pengumuman.index')] as $url) {
            $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('--tema-utama:#14532D', false)->assertSee('--tema-aksen:#D4A72C', false);
        }
        auth()->logout();
        $this->get('/login')->assertSee('--tema-utama:#14532D', false);
    }

    public function test_warna_tombol_dialog_sukses_mengikuti_warna_utama(): void
    {
        $this->kirim(['warna_utama' => '#14532D', 'warna_aksen' => '#D4A72C']);

        $html = $this->actingAs($this->admin)->withSession(['success' => 'Berhasil uji'])->get(route('admin.dashboard'))->getContent();

        $this->assertMatchesRegularExpression('/confirmButtonColor: [\'"]#14532D[\'"]/', $html);
    }

    public function test_warna_utama_terlalu_terang_atau_bukan_hex_ditolak(): void
    {
        foreach (['#FFFF00', '#FFFFFF', '#CCCCCC', 'biru', '#12345', '0B2A5B', 'red;background:url(//jahat.test/x)'] as $buruk) {
            $this->kirim(['warna_utama' => $buruk])->assertSessionHasErrors('warna_utama');
        }
        $this->assertSame('#0B2A5B', PengaturanService::warnaUtama());
        $this->assertNull($this->tersimpan('warna_utama'));                          // tidak ada yang tertulis
    }

    public function test_warna_aksen_harus_kontras_terhadap_warna_utama(): void
    {
        $this->kirim(['warna_aksen' => '#0B2A5B'])->assertSessionHasErrors('warna_aksen');          // sama persis
        $this->kirim(['warna_aksen' => '#0D2C5E'])->assertSessionHasErrors('warna_aksen');          // nyaris sama
        $this->kirim(['warna_aksen' => 'kuning'])->assertSessionHasErrors('warna_aksen');
        $this->kirim(['warna_utama' => '#14532D', 'warna_aksen' => '#1B6B3A'])->assertSessionHasErrors('warna_aksen');   // hijau di atas hijau

        $this->assertNull($this->tersimpan('warna_aksen'));
    }

    public function test_nilai_warna_rusak_di_database_kembali_ke_bawaan_dan_tidak_masuk_halaman(): void
    {
        KonfigurasiPenjadwalan::updateOrCreate(['kunci' => 'warna_utama'], ['nilai' => 'red;}body{display:none']);
        KonfigurasiPenjadwalan::updateOrCreate(['kunci' => 'warna_aksen'], ['nilai' => '#0B2A5C']);   // nyaris sama dengan utama bawaan
        PengaturanService::lupakan();

        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee('--tema-utama:#0B2A5B', false)->assertSee('--tema-aksen:#C9A227', false)->assertDontSee('body{display:none', false);

        KonfigurasiPenjadwalan::updateOrCreate(['kunci' => 'warna_utama'], ['nilai' => '#FFFF00']);   // valid tetapi terlalu terang
        PengaturanService::lupakan();
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('--tema-utama:#0B2A5B', false);
    }

    public function test_panel_masuk_mengikuti_warna_utama_kecuali_dipilih_sendiri(): void
    {
        $this->kirim(['warna_utama' => '#7A1F2B', 'warna_aksen' => '#D9B44A'])->assertSessionHasNoErrors();
        $this->assertSame('', PengaturanService::nilai('warna_login'));
        auth()->logout();
        $this->get('/login')->assertSee('background-color: #7A1F2B', false);                          // mengikuti

        $this->kirim(['warna_utama' => '#7A1F2B', 'warna_aksen' => '#D9B44A', 'warna_login' => '#112233'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/login')->assertSee('background-color: #112233', false)->assertSee('--tema-utama:#7A1F2B', false);   // khusus; sidebar tetap utama

        $this->kirim(['warna_utama' => '#7A1F2B', 'warna_aksen' => '#D9B44A', 'warna_login' => '#112233', 'login_ikut_utama' => 1])->assertSessionHasNoErrors();
        $this->assertSame('', PengaturanService::nilai('warna_login'));                               // kotak dicentang: kembali mengikuti
        auth()->logout();
        $this->get('/login')->assertSee('background-color: #7A1F2B', false);
    }

    public function test_setiap_tema_siap_pakai_lolos_validasi_dan_tampil_sebagai_pilihan(): void
    {
        $halaman = $this->actingAs($this->admin)->get(route('admin.pengaturan.bagian', 'identitas'))->assertOk();
        foreach (PengaturanService::TEMA as $slug => [$nama]) {
            $halaman->assertSee('data-tema="' . $slug . '"', false)->assertSee($nama);
        }

        foreach (PengaturanService::TEMA as $slug => [, $utama, $aksen]) {
            $this->kirim(['warna_utama' => $utama, 'warna_aksen' => $aksen])->assertSessionHasNoErrors();
            $this->assertSame(strtoupper($utama), PengaturanService::warnaUtama(), $slug);
            $this->assertSame(strtoupper($aksen), PengaturanService::warnaAksen(), $slug);
        }
    }

    public function test_hanya_admin_boleh_mengubah_warna(): void
    {
        $this->actingAs($this->akun('dosen', 'dosen-x'))->put(route('admin.pengaturan.update', 'identitas'), [
            'nama_aplikasi' => 'x', 'nama_singkat_aplikasi' => 'x', 'singkatan_institusi' => 'x', 'warna_utama' => '#14532D', 'warna_aksen' => '#D4A72C', 'overlay_login' => 45,
        ])->assertForbidden();

        $this->assertSame('#0B2A5B', PengaturanService::warnaUtama());
    }

    /** Pagar: tidak boleh ada lagi warna navy/emas tertanam di tampilan, agar tema tetap konsisten pada fitur baru. */
    public function test_tidak_ada_warna_tema_tertanam_di_tampilan_dan_kode(): void
    {
        $dibolehkan = ['Services/PengaturanService.php', 'Http/Controllers/Admin/PengaturanController.php'];   // bawaan dan contoh pada pesan
        $temuan = [];

        foreach ([resource_path('views'), app_path()] as $akar) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($akar, RecursiveDirectoryIterator::SKIP_DOTS)) as $berkas) {
                if (! str_ends_with($berkas->getFilename(), '.php')) {
                    continue;
                }
                $nisbi = str_replace('\\', '/', substr($berkas->getPathname(), strlen($akar) + 1));
                if ($akar === app_path() && in_array($nisbi, $dibolehkan, true)) {
                    continue;
                }
                if (preg_match('/#0B2A5B|#C9A227|#123A7A/i', (string) file_get_contents($berkas->getPathname()))) {
                    $temuan[] = $nisbi;
                }
            }
        }

        $this->assertSame([], $temuan, 'Warna tema tertanam; pakai var(--tema-utama) / var(--tema-aksen): ' . implode(', ', $temuan));
    }
}
