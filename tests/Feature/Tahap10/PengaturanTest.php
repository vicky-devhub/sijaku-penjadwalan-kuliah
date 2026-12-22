<?php

namespace Tests\Feature\Tahap10;

use App\Models\ActivityLog;
use App\Models\KonfigurasiPenjadwalan;
use App\Services\ConflictDetectionService;
use App\Services\PengaturanService;
use App\Services\LatarLoginService;
use App\Services\LogoService;
use Database\Seeders\KonfigurasiSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tahap8\TahapDelapanTestCase;

class PengaturanTest extends TahapDelapanTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(KonfigurasiSeeder::class);
        Storage::fake('local');
        PengaturanService::lupakan();
    }

    /** PNG sungguhan tanpa GD (tes tidak boleh bergantung pada ekstensi gambar di mesin lain). */
    private function png(int $lebar = 128, int $tinggi = 128): UploadedFile
    {
        $baris = '';
        for ($y = 0; $y < $tinggi; $y++) {
            $baris .= "\x00" . str_repeat("\x0B\x2A\x5B", $lebar);   // filter 0 + piksel RGB navy
        }
        $potong = fn (string $jenis, string $isi) => pack('N', strlen($isi)) . $jenis . $isi . pack('N', crc32($jenis . $isi));
        $biner = "\x89PNG\r\n\x1a\n" . $potong('IHDR', pack('NNCCCCC', $lebar, $tinggi, 8, 2, 0, 0, 0)) . $potong('IDAT', gzcompress($baris)) . $potong('IEND', '');

        return UploadedFile::fake()->createWithContent('logo-uji.png', $biner);
    }

    /** Data formulir lengkap yang valid; $ubah menimpa sebagian. */
    private function data(array $ubah = []): array
    {
        return array_replace([
            'nama_universitas' => 'Universitas Cokroaminoto Palopo', 'nama_fakultas' => 'Fakultas Teknik Komputer', 'nama_prodi' => 'Informatika',
            'kota' => 'Palopo', 'jabatan_dekan' => 'Dekan Fakultas Teknik Komputer', 'jabatan_kaprodi' => 'Ketua Prodi Informatika',
            // Formulir nyata sudah terisi nilai awal dari benih (KonfigurasiSeeder), jadi itulah yang terkirim bila admin tidak mengubahnya.
            'pejabat_dekan_nama' => 'Toxyer, S.Kom., M.Pd.', 'pejabat_dekan_nidn' => '', 'pejabat_kaprodi_nama' => 'Bojqf Hot Kpaysot, S.Kom., M.Kom.', 'pejabat_kaprodi_nidn' => '0000000001',
            'nama_aplikasi' => 'Sistem Informasi Penjadwalan Mata Kuliah', 'nama_singkat_aplikasi' => 'SI Penjadwalan Kuliah', 'singkatan_institusi' => 'UNCP',
            'alamat_institusi' => '', 'kontak_institusi' => '', 'warna_utama' => '#0B2A5B', 'warna_aksen' => '#C9A227', 'warna_login' => '', 'overlay_login' => 45,
            'hari_aktif' => [1, 2, 3, 4, 5, 6],
            'jam_mulai_operasional' => '07:30', 'jam_selesai_operasional' => '18:00', 'istirahat_mulai' => '12:30', 'istirahat_selesai' => '13:00',
            'jumat_blokir_mulai' => '11:30', 'jumat_blokir_selesai' => '13:00', 'menit_per_sks' => 50,
            'retensi_log_hari' => 365, 'retensi_notifikasi_hari' => 90, 'retensi_impor_jam' => 24,
        ], $ubah);
    }

    /** Kolom tiap halaman Pengaturan, ditulis eksplisit agar tes tidak ikut berubah bila definisi di kode berubah. */
    private const BAGIAN = [
        'identitas' => ['nama_aplikasi', 'nama_singkat_aplikasi', 'singkatan_institusi', 'warna_utama', 'warna_aksen', 'warna_login', 'login_ikut_utama', 'overlay_login', 'logo', 'hapus_logo', 'latar_login', 'hapus_latar_login'],
        'institusi' => ['nama_universitas', 'nama_fakultas', 'nama_prodi', 'kota', 'alamat_institusi', 'kontak_institusi', 'jabatan_dekan', 'jabatan_kaprodi',
                        'pejabat_dekan_nama', 'pejabat_dekan_nidn', 'pejabat_kaprodi_nama', 'pejabat_kaprodi_nidn'],
        'jadwal'    => ['hari_aktif', 'jam_mulai_operasional', 'jam_selesai_operasional', 'istirahat_mulai', 'istirahat_selesai', 'jumat_blokir_mulai', 'jumat_blokir_selesai', 'menit_per_sks'],
        'retensi'   => ['retensi_log_hari', 'retensi_notifikasi_hari', 'retensi_impor_jam'],
    ];

    /** Halaman tempat sebuah kolom berada. */
    private function bagianDari(string $kolom): string
    {
        foreach (self::BAGIAN as $bagian => $kolomnya) {
            if (in_array($kolom, $kolomnya, true)) {
                return $bagian;
            }
        }
        $this->fail("Kolom tidak dikenal pada tes: $kolom");
    }

    /** Kirim satu halaman Pengaturan persis seperti formulirnya: hanya kolom halaman itu. */
    private function kirim(string $bagian, array $ubah = [])
    {
        $isi = array_intersect_key($this->data($ubah), array_flip(self::BAGIAN[$bagian]));

        return $this->actingAs($this->admin)->from(route('admin.pengaturan.bagian', $bagian))->put(route('admin.pengaturan.update', $bagian), $isi);
    }

    /**
     * Ubah beberapa kolom; halaman yang bersangkutan dikirim satu per satu (urutan halaman). Yang dikembalikan
     * adalah tanggapan halaman terakhir. $bagian memaksa halaman bila tidak ada kolom yang diubah.
     */
    private function simpan(array $ubah = [], ?string $bagian = null)
    {
        $daftar = $bagian ? [$bagian] : array_values(array_unique(array_map(fn ($k) => $this->bagianDari($k), array_keys($ubah))));
        $daftar = array_values(array_intersect(array_keys(self::BAGIAN), $daftar));
        $this->assertNotEmpty($daftar, 'simpan() butuh kolom atau nama halaman');

        $r = null;
        foreach ($daftar as $b) {
            $r = $this->kirim($b, $ubah);
        }

        return $r;
    }

    // ---------------- logo dan identitas sistem ----------------

    public function test_unggah_logo_tersimpan_disajikan_dan_tercatat(): void
    {
        $this->simpan(['logo' => $this->png()])->assertSessionHasNoErrors();

        $this->assertTrue(LogoService::ada());
        $this->assertSame('branding/logo.png', LogoService::path());
        $r = $this->get(route('logo'))->assertOk();                                   // publik: tanpa login
        $this->assertSame('image/png', $r->headers->get('Content-Type'));
        $this->assertStringContainsString('Logo', ActivityLog::where('deskripsi', 'like', 'Mengubah pengaturan:%')->value('deskripsi'));
        $this->assertStringStartsWith('data:image/png;base64,', LogoService::dataUri());
    }

    public function test_logo_tampil_di_halaman_masuk_dan_sidebar_dan_singkatan_bila_belum_ada(): void
    {
        $this->get('/login')->assertOk()->assertDontSee('alt="Logo"', false)->assertSee('UNCP');

        $this->simpan(['logo' => $this->png()])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/login')->assertSee(route('logo'), false)->assertSee('alt="Logo"', false);
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee(route('logo'), false);
    }

    public function test_logo_baru_menggantikan_yang_lama_dan_dapat_dihapus(): void
    {
        $this->simpan(['logo' => $this->png(100, 100)])->assertSessionHasNoErrors();
        $this->simpan(['logo' => $this->png(200, 200)])->assertSessionHasNoErrors();
        $this->assertCount(1, Storage::disk('local')->files('branding'));

        $this->simpan(['hapus_logo' => 1])->assertSessionHasNoErrors();

        $this->assertFalse(LogoService::ada());
        $this->assertSame([], Storage::disk('local')->files('branding'));
        auth()->logout();
        $this->get(route('logo'))->assertNotFound();
    }

    public function test_logo_tidak_valid_ditolak_dan_logo_lama_aman(): void
    {
        $this->simpan(['logo' => $this->png()])->assertSessionHasNoErrors();
        $sebelum = file_get_contents(LogoService::pathLengkap());
        $tolak = fn ($berkas) => $this->simpan(['logo' => $berkas])->assertSessionHasErrors('logo');

        $tolak(UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'));
        $tolak(UploadedFile::fake()->createWithContent('logo.php', '<?php system($_GET["c"]);'));
        $tolak(UploadedFile::fake()->createWithContent('logo.png', 'ini bukan gambar'));      // ekstensi png, isi teks
        $tolak($this->png(32, 32));                                                          // terlalu kecil
        $tolak(UploadedFile::fake()->create('besar.png', 2048, 'image/png'));                // lebih dari 1 MB

        $this->assertSame($sebelum, file_get_contents(LogoService::pathLengkap()));
    }

    public function test_identitas_sistem_dipakai_di_sidebar_judul_dan_halaman_masuk(): void
    {
        $this->simpan(['nama_aplikasi' => 'Sistem Jadwal Uji Panjang', 'nama_singkat_aplikasi' => 'SisJad Uji', 'singkatan_institusi' => 'UJI', 'nama_prodi' => 'Prodi Uji', 'nama_fakultas' => 'Fakultas Uji', 'nama_universitas' => 'Universitas Uji'])
            ->assertSessionHasNoErrors();
        PengaturanService::lupakan();
        auth()->logout();                                                  // /login mengalihkan pengguna yang sudah masuk

        $this->get('/login')->assertSee('Sistem Jadwal Uji Panjang')->assertSee('Fakultas Uji')->assertSee('Universitas Uji')->assertSee('Program Studi Prodi Uji');
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee('SisJad Uji')->assertSee('Prodi Uji &middot; UJI', false);
    }

    public function test_alamat_dan_kontak_dicetak_di_kepala_pdf_hanya_bila_diisi(): void
    {
        $kepala = fn () => view('admin.impor-ekspor.pdf-kepala', ['ta' => $this->ta])->render();
        $this->assertStringNotContainsString('Jl. Uji', $kepala());

        $this->simpan(['alamat_institusi' => 'Jl. Uji No. 1, Palopo', 'kontak_institusi' => 'info@uji.test', 'logo' => $this->png()])->assertSessionHasNoErrors();
        PengaturanService::lupakan();

        $html = $kepala();
        $this->assertStringContainsString('Jl. Uji No. 1, Palopo', $html);
        $this->assertStringContainsString('info@uji.test', $html);
        $this->assertStringContainsString('data:image/png;base64,', $html);
    }

    // ---------------- panel halaman masuk: warna dan gambar latar ----------------

    public function test_tanpa_pengaturan_panel_masuk_tetap_biru_bawaan_dengan_teks_putih(): void
    {
        $this->get('/login')->assertOk()->assertSee('background-color: #0B2A5B', false)->assertSee('text-white', false)->assertDontSee('background-image', false);
    }

    public function test_warna_panel_masuk_dapat_diubah_dan_teks_menyesuaikan_kecerahan(): void
    {
        $this->simpan(['warna_login' => '#1a7f4b'])->assertSessionHasNoErrors();
        $this->assertSame('#1A7F4B', PengaturanService::nilai('warna_login'));          // disimpan huruf besar
        auth()->logout();
        $this->get('/login')->assertSee('background-color: #1A7F4B', false)->assertSee('text-white', false);

        $this->actingAs($this->admin);
        $this->simpan(['warna_login' => '#F5E9C8'])->assertSessionHasNoErrors();         // warna terang: teks gelap
        auth()->logout();
        $this->get('/login')->assertSee('background-color: #F5E9C8', false)->assertSee('text-slate-900', false);
    }

    public function test_warna_dan_kekuatan_lapisan_tidak_valid_ditolak(): void
    {
        foreach (['merah', '#12345', '#GGGGGG', '0B2A5B', 'red;background:url(//jahat.test/x)', '#0B2A5B;'] as $buruk) {
            $this->simpan(['warna_login' => $buruk])->assertSessionHasErrors('warna_login');
        }
        $this->simpan(['overlay_login' => 91])->assertSessionHasErrors('overlay_login');
        $this->simpan(['overlay_login' => -1])->assertSessionHasErrors('overlay_login');

        $this->assertSame('#0B2A5B', PengaturanService::warnaLogin());
    }

    public function test_nilai_warna_rusak_di_database_tidak_pernah_masuk_ke_halaman(): void
    {
        KonfigurasiPenjadwalan::updateOrCreate(['kunci' => 'warna_login'], ['nilai' => 'red;background:url(//jahat.test/x)']);
        PengaturanService::lupakan();

        $this->get('/login')->assertOk()->assertSee('background-color: #0B2A5B', false)->assertDontSee('jahat.test');
    }

    public function test_gambar_latar_diunggah_disajikan_dan_dipakai_di_halaman_masuk(): void
    {
        $this->simpan(['latar_login' => $this->png(1000, 600), 'overlay_login' => 60])->assertSessionHasNoErrors();

        $this->assertTrue(LatarLoginService::ada());
        $this->assertSame('branding/latar-login.png', LatarLoginService::path());
        auth()->logout();

        $this->get(route('latar-login'))->assertOk();
        $this->get('/login')->assertSee("background-image: url('" . route('latar-login'), false)->assertSee('opacity: 0.60', false)->assertSee('text-white', false);
        $this->assertStringContainsString('Gambar latar halaman masuk', ActivityLog::where('deskripsi', 'like', 'Mengubah pengaturan:%')->value('deskripsi'));
    }

    public function test_gambar_latar_dan_logo_berdiri_sendiri_dan_latar_dapat_dihapus(): void
    {
        $this->simpan(['logo' => $this->png(), 'latar_login' => $this->png(1000, 600)])->assertSessionHasNoErrors();
        $this->assertCount(2, Storage::disk('local')->files('branding'));

        $this->simpan(['hapus_latar_login' => 1])->assertSessionHasNoErrors();
        $this->assertFalse(LatarLoginService::ada());
        $this->assertTrue(LogoService::ada());                          // logo tidak ikut terhapus

        $this->simpan(['hapus_logo' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], Storage::disk('local')->files('branding'));
        auth()->logout();
        $this->get(route('latar-login'))->assertNotFound();
        $this->get('/login')->assertDontSee('background-image', false);
    }

    public function test_gambar_latar_tidak_valid_ditolak_dan_yang_lama_aman(): void
    {
        $this->simpan(['latar_login' => $this->png(1000, 600)])->assertSessionHasNoErrors();
        $sebelum = file_get_contents(LatarLoginService::pathLengkap());
        $tolak = fn ($berkas) => $this->simpan(['latar_login' => $berkas])->assertSessionHasErrors('latar_login');

        $tolak(UploadedFile::fake()->createWithContent('latar.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'));
        $tolak(UploadedFile::fake()->createWithContent('latar.php', '<?php system($_GET["c"]);'));
        $tolak(UploadedFile::fake()->createWithContent('latar.png', 'ini bukan gambar'));
        $tolak($this->png(400, 300));                                                         // di bawah 800x500
        $tolak(UploadedFile::fake()->create('besar.png', 3072, 'image/png'));                 // lebih dari 2 MB

        $this->assertSame($sebelum, file_get_contents(LatarLoginService::pathLengkap()));
    }

    public function test_hanya_admin_boleh_mengubah_panel_masuk(): void
    {
        $this->actingAs($this->akun('mahasiswa', 'mhs-x'))->put(route('admin.pengaturan.update', 'identitas'), $this->data(['warna_login' => '#000000', 'latar_login' => $this->png(1000, 600)]))->assertForbidden();

        $this->assertFalse(LatarLoginService::ada());
        $this->assertSame('#0B2A5B', PengaturanService::warnaLogin());
    }

    public function test_hanya_admin_boleh_mengunggah_logo(): void
    {
        $this->actingAs($this->akun('dosen', 'dosen-x'))->put(route('admin.pengaturan.update', 'identitas'), $this->data(['logo' => $this->png()]))->assertForbidden();

        $this->assertFalse(LogoService::ada());
    }

    // ---------------- akses, submenu, dan tampilan ----------------

    public function test_pengaturan_membuka_halaman_pertama_dan_submenu_tampil_di_semua_halaman(): void
    {
        $this->actingAs($this->admin)->get(route('admin.pengaturan.index'))->assertRedirect(route('admin.pengaturan.bagian', 'identitas'));

        foreach (array_keys(self::BAGIAN) as $bagian) {
            $r = $this->actingAs($this->admin)->get(route('admin.pengaturan.bagian', $bagian))->assertOk();
            $r->assertSeeInOrder(['Identitas Sistem dan Logo', 'Institusi dan Tanda Tangan', 'Aturan Jadwal', 'Masa Simpan Data']);
            foreach (array_keys(self::BAGIAN) as $tujuan) {
                $r->assertSee('href="' . route('admin.pengaturan.bagian', $tujuan) . '"', false);        // keempat tautan submenu ada
            }
        }
    }

    public function test_setiap_halaman_hanya_memuat_isiannya_sendiri(): void
    {
        $lihat = fn (string $b) => $this->actingAs($this->admin)->get(route('admin.pengaturan.bagian', $b))->assertOk();

        $lihat('identitas')->assertSee('name="nama_aplikasi"', false)->assertSee('name="logo"', false)->assertSee('enctype="multipart/form-data"', false)
            ->assertDontSee('name="kota"', false)->assertDontSee('name="menit_per_sks"', false)->assertDontSee('name="retensi_log_hari"', false);
        $lihat('institusi')->assertSee('Universitas Cokroaminoto Palopo')->assertSee('Toxyer, S.Kom., M.Pd.')->assertSee('name="alamat_institusi"', false)
            ->assertDontSee('name="logo"', false)->assertDontSee('name="jam_mulai_operasional"', false);
        $lihat('jadwal')->assertSee('value="07:30"', false)->assertSee('name="hari_aktif[]"', false)->assertSee('name="menit_per_sks"', false)
            ->assertDontSee('name="nama_prodi"', false)->assertDontSee('name="retensi_log_hari"', false);
        $lihat('retensi')->assertSee('name="retensi_log_hari"', false)->assertSee('name="retensi_impor_jam"', false)
            ->assertDontSee('name="kota"', false)->assertDontSee('name="jam_mulai_operasional"', false);
    }

    public function test_halaman_yang_tidak_dikenal_ditolak(): void
    {
        $this->actingAs($this->admin)->get('/admin/pengaturan/tidak-ada')->assertNotFound();
        $this->actingAs($this->admin)->put('/admin/pengaturan/tidak-ada', $this->data())->assertNotFound();
    }

    public function test_hanya_admin_yang_boleh(): void
    {
        $dosen = $this->akun('dosen', 'dosen-x');
        foreach (array_keys(self::BAGIAN) as $bagian) {
            $this->actingAs($dosen)->get(route('admin.pengaturan.bagian', $bagian))->assertForbidden();
            $this->actingAs($this->akun('mahasiswa', 'mhs-' . $bagian))->put(route('admin.pengaturan.update', $bagian), $this->data())->assertForbidden();
        }
        $this->actingAs($dosen)->get(route('admin.pengaturan.index'))->assertForbidden();
    }

    public function test_menyimpan_satu_halaman_tidak_menyentuh_kolom_halaman_lain(): void
    {
        // Kolom halaman lain yang ikut terkirim (mis. dari formulir lama) diabaikan.
        $this->actingAs($this->admin)->put(route('admin.pengaturan.update', 'jadwal'), $this->data(['menit_per_sks' => 45, 'kota' => 'Tidak Boleh', 'retensi_log_hari' => 999, 'nama_prodi' => 'Tidak Boleh']))
            ->assertSessionHasNoErrors();

        $this->assertSame('45', PengaturanService::nilai('menit_per_sks'));
        $this->assertSame('Palopo', PengaturanService::nilai('kota'));
        $this->assertSame('365', PengaturanService::nilai('retensi_log_hari'));
        $this->assertSame('Informatika', PengaturanService::nilai('nama_prodi'));
    }

    public function test_kolom_wajib_halaman_lain_tidak_menghalangi_penyimpanan(): void
    {
        $this->actingAs($this->admin)->put(route('admin.pengaturan.update', 'retensi'), ['retensi_log_hari' => 400, 'retensi_notifikasi_hari' => 90, 'retensi_impor_jam' => 24])
            ->assertSessionHasNoErrors();

        $this->assertSame('400', PengaturanService::nilai('retensi_log_hari'));
    }

    // ---------------- menyimpan ----------------

    public function test_perubahan_tersimpan_tercatat_dan_berlaku_pada_deteksi_bentrok(): void
    {
        $this->simpan(['jam_selesai_operasional' => '17:00', 'hari_aktif' => [1, 2, 3, 4, 5], 'kota' => 'Luwu', 'menit_per_sks' => 45, 'retensi_log_hari' => 400])
            ->assertRedirect(route('admin.pengaturan.bagian', 'retensi'))->assertSessionHas('success');

        $this->assertSame('17:00', KonfigurasiPenjadwalan::nilai('jam_selesai_operasional'));
        $this->assertSame('[1,2,3,4,5]', KonfigurasiPenjadwalan::nilai('hari_aktif'));
        $this->assertSame('45', KonfigurasiPenjadwalan::nilai('menit_per_sks'));
        $this->assertSame('400', KonfigurasiPenjadwalan::nilai('retensi_log_hari'));
        $this->assertSame('Luwu', PengaturanService::institusi('kota'));

        // Setiap halaman yang disimpan mencatat satu entri riwayat; periksa gabungannya.
        $catatan = ActivityLog::where('aksi', 'ubah')->where('deskripsi', 'like', 'Mengubah pengaturan:%')->pluck('deskripsi');
        $this->assertCount(3, $catatan);                                                      // institusi, jadwal, retensi
        $gabung = $catatan->implode(' | ');
        foreach (['Kota penandatanganan', 'Hari kuliah aktif', 'Jam kuliah paling akhir', 'Menit per SKS', 'Simpan riwayat aktivitas'] as $label) {
            $this->assertStringContainsString($label, $gabung);
        }

        // Mesin penjadwalan membaca tabel yang sama: batas akhir 17.00 dan Sabtu tidak lagi aktif.
        $mkId = $this->sisip('Pembanding Uji', $this->dosen, $this->kB, 1, '07:30:00', '10:00:00')->mata_kuliah_id;
        $periksa = fn (int $hari, string $mulai, string $selesai) => app(ConflictDetectionService::class)->periksa([
            'tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $mkId, 'hari' => $hari, 'jam_mulai' => $mulai, 'jam_selesai' => $selesai,
        ]);

        $this->assertContains('jam_operasional', array_column($periksa(2, '15:00', '17:30')['peringatan'], 'jenis'));
        $this->assertContains('hari', array_column($periksa(6, '08:00', '10:30')['bentrok'], 'jenis'));
    }

    public function test_tanpa_perubahan_tidak_mencatat_aktivitas(): void
    {
        foreach (array_keys(self::BAGIAN) as $bagian) {
            $this->simpan([], $bagian)->assertSessionHas('success', 'Tidak ada perubahan untuk disimpan.');
        }

        $this->assertSame(0, ActivityLog::where('deskripsi', 'like', 'Mengubah pengaturan:%')->count());
    }

    public function test_peringatan_bila_jadwal_lama_berada_di_luar_aturan_baru(): void
    {
        $this->sisip('Kuliah Sore Uji', $this->dosen, $this->kA, 1, '15:00:00', '17:30:00', 'published');

        $this->simpan(['jam_selesai_operasional' => '17:00'])->assertSessionHas('success', fn ($p) => str_contains($p, '1 jadwal yang sudah ada'));
    }

    public function test_tidak_ada_peringatan_bila_semua_jadwal_masih_sesuai(): void
    {
        $this->sisip('Kuliah Pagi Uji', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');

        $this->simpan(['kota' => 'Makassar'])->assertSessionHas('success', fn ($p) => ! str_contains($p, 'Perhatian'));
    }

    // ---------------- validasi ----------------

    public function test_isian_tidak_valid_ditolak_dan_tidak_menyimpan_apa_pun(): void
    {
        $tolak = function (array $ubah, string $kolom) {
            $this->simpan($ubah)->assertSessionHasErrors($kolom);
            $this->assertSame('18:00', KonfigurasiPenjadwalan::nilai('jam_selesai_operasional'));
            $this->assertSame('50', KonfigurasiPenjadwalan::nilai('menit_per_sks'));
        };

        $tolak(['jam_selesai_operasional' => '07:00'], 'jam_selesai_operasional');                    // akhir sebelum awal
        $tolak(['jam_mulai_operasional' => 'pagi'], 'jam_mulai_operasional');                          // format jam
        $tolak(['istirahat_mulai' => '13:00', 'istirahat_selesai' => '12:30'], 'istirahat_selesai');
        $tolak(['istirahat_mulai' => '06:00'], 'istirahat_mulai');                                     // istirahat di luar jam kuliah
        $tolak(['jumat_blokir_mulai' => '13:00', 'jumat_blokir_selesai' => '11:30'], 'jumat_blokir_selesai');
        $tolak(['hari_aktif' => []], 'hari_aktif');
        $tolak(['hari_aktif' => [1, 9]], 'hari_aktif.1');
        $tolak(['menit_per_sks' => 5], 'menit_per_sks');
        $tolak(['menit_per_sks' => 'lima puluh'], 'menit_per_sks');
        $tolak(['retensi_log_hari' => 1], 'retensi_log_hari');
        $tolak(['retensi_notifikasi_hari' => 0], 'retensi_notifikasi_hari');
        $tolak(['retensi_impor_jam' => 500], 'retensi_impor_jam');
        $tolak(['nama_universitas' => ''], 'nama_universitas');
        $tolak(['kota' => str_repeat('x', 61)], 'kota');
    }

    public function test_nama_pejabat_boleh_kosong_dan_nilai_terkirim_dipakai_form_ekspor(): void
    {
        $this->simpan(['pejabat_dekan_nama' => 'Dr. Uji, M.T.', 'pejabat_dekan_nidn' => '1234567890', 'pejabat_kaprodi_nama' => ''])->assertSessionHasNoErrors();
        $this->assertSame('', PengaturanService::nilai('pejabat_kaprodi_nama'));     // dikosongkan: tidak jatuh kembali ke benih

        $this->actingAs($this->admin)->get(route('admin.impor-ekspor.index'))->assertOk()->assertSee('Dr. Uji, M.T.')->assertSee('1234567890');
    }

    public function test_kolom_teks_di_escape(): void
    {
        $this->simpan(['nama_prodi' => '<script>alert(1)</script>'])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)->get(route('admin.pengaturan.bagian', 'institusi'))->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    // ---------------- dokumen dan pembersihan ----------------

    public function test_kepala_dan_tanda_tangan_pdf_memakai_pengaturan(): void
    {
        $this->simpan(['nama_universitas' => 'Universitas Uji Baru', 'kota' => 'Kota Uji', 'jabatan_kaprodi' => 'Kaprodi Uji'])->assertSessionHasNoErrors();
        PengaturanService::lupakan();

        $kepala = view('admin.impor-ekspor.pdf-kepala', ['ta' => $this->ta])->render();
        $ttd = view('admin.impor-ekspor.pdf-ttd', ['tanggal' => '7 Desember 2026', 'pejabat' => ['dekan_nama' => null, 'dekan_nidn' => null, 'kaprodi_nama' => null, 'kaprodi_nidn' => null]])->render();

        $this->assertStringContainsString('UNIVERSITAS UJI BARU', $kepala);
        $this->assertStringContainsString('Kota Uji, 7 Desember 2026', $ttd);
        $this->assertStringContainsString('Kaprodi Uji', $ttd);
    }

    public function test_perintah_pembersihan_memakai_masa_simpan_dari_pengaturan(): void
    {
        $a = ActivityLog::create(['aksi' => 'ubah', 'deskripsi' => 'Log Tiga Puluh Hari Uji']);
        $a->forceFill(['created_at' => now()->subDays(40)])->save();
        $this->artisan('sistem:bersihkan')->assertExitCode(0);
        $this->assertSame(1, ActivityLog::where('deskripsi', 'Log Tiga Puluh Hari Uji')->count());      // bawaan 365 hari: tetap

        $this->simpan(['retensi_log_hari' => 30])->assertSessionHasNoErrors();
        $this->artisan('sistem:bersihkan')->assertExitCode(0);
        $this->assertSame(0, ActivityLog::where('deskripsi', 'Log Tiga Puluh Hari Uji')->count());      // kini 30 hari: terhapus
    }

    public function test_opsi_perintah_mengalahkan_pengaturan(): void
    {
        $this->simpan(['retensi_log_hari' => 30])->assertSessionHasNoErrors();
        $a = ActivityLog::create(['aksi' => 'ubah', 'deskripsi' => 'Log Empat Puluh Hari Uji']);
        $a->forceFill(['created_at' => now()->subDays(40)])->save();

        $this->artisan('sistem:bersihkan', ['--log-hari' => 100])->assertExitCode(0);

        $this->assertSame(1, ActivityLog::where('deskripsi', 'Log Empat Puluh Hari Uji')->count());
    }
}
