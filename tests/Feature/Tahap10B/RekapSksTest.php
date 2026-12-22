<?php

namespace Tests\Feature\Tahap10B;

use App\Models\ActivityLog;
use App\Models\BebanTambahan;
use App\Models\Dosen;
use App\Models\JabatanStruktural;
use App\Models\Kelas;
use App\Models\Penugasan;
use App\Models\Semester;
use App\Models\TahunAkademik;
use App\Services\RekapSksService;
use Database\Seeders\JabatanStrukturalSeeder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10B-3a: Rekap SKS Dosen (pratinjau, ekspor Excel berformat rekap) dan beban tambahan. */
class RekapSksTest extends TahapTujuhTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(JabatanStrukturalSeeder::class);
        $this->actingAs($this->admin);
    }

    private function dosenBaru(string $nama, array $tambahan = []): Dosen
    {
        return Dosen::create($tambahan + ['nama_lengkap' => $nama, 'nama_kunci' => Dosen::buatNamaKunci($nama)]);
    }

    private function susun(array $f = []): array
    {
        return app(RekapSksService::class)->susun($this->ta, $f);
    }

    private function dosenRekap(array $susunan, Dosen $d): array
    {
        return collect($susunan['dosen'])->firstWhere('id', $d->id);
    }

    private function bukaExcel(string $isi)
    {
        $berkas = tempnam(sys_get_temp_dir(), 'rekap') . '.xlsx';
        file_put_contents($berkas, $isi);
        $buku = IOFactory::load($berkas);
        unlink($berkas);

        return $buku->getActiveSheet();
    }

    // ---------- Penyusunan data ----------

    public function test_baris_diambil_dari_jadwal_resmi_dengan_peserta_dan_sks_efektif(): void
    {
        $d = $this->dosenBaru('Rekap Satu, S.Kom., M.Kom.', ['kualifikasi' => 'S2', 'kode_status' => 'DTY', 'jabatan_fungsional' => 'Lektor']);
        $this->sisip('Basis Data', $d, $this->kA, 1, '07:30:00', '10:00:00', 'published', null, 3);
        $this->sisip('Algoritma', $d, $this->kB, 2, '07:30:00', '10:00:00', 'draft', null, 2);

        $r = $this->dosenRekap($this->susun(), $d);

        $this->assertSame(['Algoritma', 'Basis Data'], array_column($r['baris'], 'mk'));     // urut nama mata kuliah
        $this->assertSame(['3B', '3A'], array_column($r['baris'], 'kelas'));
        $this->assertSame([30, 30], array_column($r['baris'], 'peserta'));                   // jumlah mahasiswa kelas
        $this->assertSame([2, 3], array_column($r['baris'], 'sks'));
        $this->assertSame(['INFORMATIKA', 'INFORMATIKA'], array_column($r['baris'], 'prodi'));
        $this->assertSame(5, $r['total']);
        $this->assertSame('S2', $r['kualifikasi']);
        $this->assertSame('DTY', $r['status']);
        $this->assertSame('LEKTOR', $r['fungsional']);
        $this->assertSame('-', $r['struktural']);
    }

    public function test_kelas_gabungan_dihitung_satu_baris_dan_sks_sekali(): void
    {
        $d = $this->dosenBaru('Rekap Gabungan, S.Kom.');
        $this->sisip('Agama', $d, [$this->kA, $this->kB], 1, '07:30:00', '09:00:00', 'published', null, 2);

        $r = $this->dosenRekap($this->susun(), $d);

        $this->assertCount(1, $r['baris']);
        $this->assertSame('3A, 3B', $r['baris'][0]['kelas']);
        $this->assertSame(60, $r['baris'][0]['peserta']);
        $this->assertSame(2, $r['total']);                       // bukan 4
    }

    public function test_sks_override_penugasan_dipakai(): void
    {
        $d = $this->dosenBaru('Rekap Override, S.Kom.');
        $j = $this->sisip('Proyek', $d, $this->kA, 1, '07:30:00', '10:00:00', 'published', null, 3);
        Penugasan::whereKey($j->penugasan_id)->update(['sks_override' => 4]);

        $this->assertSame(4, $this->dosenRekap($this->susun(), $d)['total']);
    }

    public function test_beban_lebih_adalah_total_dikurangi_sks_wajib_dan_bisa_negatif(): void
    {
        $dekan = $this->dosenBaru('Rekap Dekan, S.Kom.', ['jabatan_struktural_id' => JabatanStruktural::where('nama', 'Dekan')->value('id')]);
        $this->sisip('MK A', $dekan, $this->kA, 1, '07:30:00', '10:00:00', 'published', null, 6);      // 6 - 3 = +3
        $biasa = $this->dosenBaru('Rekap Biasa, S.Kom.');
        $this->sisip('MK B', $biasa, $this->kB, 2, '07:30:00', '10:00:00', 'published', null, 3);      // 3 - 12 = -9
        $pas = $this->dosenBaru('Rekap Pas, S.Kom.', ['sks_wajib_khusus' => 2]);
        $this->sisip('MK C', $pas, $this->kC, 3, '07:30:00', '10:00:00', 'published', null, 2);        // 2 - 2 = 0

        $s = $this->susun();

        $this->assertSame(3, $this->dosenRekap($s, $dekan)['beban']);
        $this->assertSame(-9, $this->dosenRekap($s, $biasa)['beban']);
        $this->assertSame(12, $this->dosenRekap($s, $biasa)['wajib']);
        $this->assertSame(0, $this->dosenRekap($s, $pas)['beban']);
        $this->assertSame(2, $this->dosenRekap($s, $pas)['wajib']);
        $this->assertSame(1, $s['ringkasan']['lebih']);
        $this->assertSame(1, $s['ringkasan']['kurang']);
        $this->assertSame(3, $s['ringkasan']['dosen']);
        $this->assertSame(11, $s['ringkasan']['sks']);
    }

    public function test_urutan_dosen_mengikuti_nama_tanpa_gelar(): void
    {
        $b = $this->dosenBaru('Dr. Budi, S.Pd., M.Pd.');
        $a = $this->dosenBaru('Zainal, S.Kom.');
        $c = $this->dosenBaru('Ahmad, S.Kom.');
        $this->sisip('MK 1', $a, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK 2', $b, $this->kB, 2, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK 3', $c, $this->kC, 3, '07:30:00', '09:00:00', 'published');

        $this->assertSame([$c->id, $b->id, $a->id], array_column($this->susun()['dosen'], 'id'));
    }

    public function test_filter_status_dan_versi_lama_tidak_ikut_secara_bawaan(): void
    {
        $d = $this->dosenBaru('Rekap Status, S.Kom.');
        $this->sisip('MK Pub', $d, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Draf', $d, $this->kB, 2, '07:30:00', '09:00:00', 'draft');
        $this->sisip('MK Lama', $d, $this->kC, 3, '07:30:00', '09:00:00', 'archived');

        $this->assertSame(['MK Draf', 'MK Pub'], array_column($this->dosenRekap($this->susun(), $d)['baris'], 'mk'));
        $this->assertSame(['MK Pub'], array_column($this->dosenRekap($this->susun(['status' => 'published']), $d)['baris'], 'mk'));
    }

    public function test_jadwal_tanpa_dosen_dan_kelas_tanpa_jumlah_mahasiswa_memberi_peringatan(): void
    {
        $d = $this->dosenBaru('Rekap Peringatan, S.Kom.');
        $this->sisip('MK Tanpa Dosen', null, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        Kelas::whereKey($this->kB->id)->update(['jumlah_mhs' => null]);
        $this->sisip('MK Tanpa Jumlah', $d, $this->kB, 2, '07:30:00', '09:00:00', 'published');

        $s = $this->susun();

        $this->assertCount(2, $s['peringatan']);
        $this->assertSame([$d->id], array_column($s['dosen'], 'id'));
        $this->assertNull($this->dosenRekap($s, $d)['baris'][0]['peserta']);
    }

    public function test_dosen_tanpa_beban_hanya_ikut_bila_diminta(): void
    {
        $kosong = $this->dosenBaru('Rekap Kosong, S.Kom.');
        $this->sisip('MK X', $this->dosen, $this->kA, 1, '07:30:00', '09:00:00', 'published');

        $this->assertNotContains($kosong->id, array_column($this->susun()['dosen'], 'id'));
        $semua = $this->susun(['semua_dosen' => true]);
        $this->assertContains($kosong->id, array_column($semua['dosen'], 'id'));
        $this->assertSame([], $this->dosenRekap($semua, $kosong)['baris']);
        $this->assertSame(-12, $this->dosenRekap($semua, $kosong)['beban']);
    }

    // ---------- Beban tambahan ----------

    public function test_beban_tambahan_ditambah_dihitung_dan_dihapus(): void
    {
        $d = $this->dosenBaru('Rekap Pasca, S.Pd., M.Pd.');

        $this->post(route('admin.beban-tambahan.store', $d), [
            'tahun_akademik_id' => $this->ta->id, 'mata_kuliah' => '  Review   Artikel Internasional ', 'kelas' => 'A',
            'jumlah_peserta' => 22, 'sks' => 2, 'prodi' => 'pasca pmat',
        ])->assertRedirect(route('admin.dosen.show', $d))->assertSessionHas('success');

        $b = BebanTambahan::firstOrFail();
        $this->assertSame('Review Artikel Internasional', $b->mata_kuliah);
        $this->assertSame('PASCA PMAT', $b->prodi);
        $this->assertTrue(ActivityLog::where('aksi', 'tambah')->where('deskripsi', 'like', '%Review Artikel Internasional%')->exists());

        $r = $this->dosenRekap($this->susun(), $d);
        $this->assertSame([['mk' => 'Review Artikel Internasional', 'kelas' => 'A', 'peserta' => 22, 'sks' => 2, 'prodi' => 'PASCA PMAT']], $r['baris']);

        $this->get(route('admin.dosen.show', $d))->assertOk()->assertSee('Review Artikel Internasional')->assertSee('PASCA PMAT');

        $this->delete(route('admin.beban-tambahan.destroy', $b))->assertRedirect(route('admin.dosen.show', $d));
        $this->assertSame(0, BebanTambahan::count());
    }

    public function test_beban_tambahan_tanpa_kelas_dan_peserta_diterima_dan_digabung_dengan_jadwal(): void
    {
        $d = $this->dosenBaru('Rekap Campur, S.Kom.');
        $this->sisip('MK Prodi Sendiri', $d, $this->kA, 1, '07:30:00', '09:00:00', 'published', null, 3);
        $this->post(route('admin.beban-tambahan.store', $d), ['tahun_akademik_id' => $this->ta->id, 'mata_kuliah' => 'Writing for Academic', 'sks' => 2, 'prodi' => 'PBING']);

        $r = $this->dosenRekap($this->susun(), $d);

        $this->assertSame(5, $r['total']);
        $this->assertSame(['MK Prodi Sendiri', 'Writing for Academic'], array_column($r['baris'], 'mk'));
        $this->assertSame(['', null], [$r['baris'][1]['kelas'], $r['baris'][1]['peserta']]);
    }

    public function test_beban_tambahan_tahun_lain_tidak_ikut(): void
    {
        $d = $this->dosenBaru('Rekap Lain, S.Kom.');
        $lain = TahunAkademik::create(['kode' => '2025/2026', 'periode' => 'genap', 'is_aktif' => false]);
        BebanTambahan::create(['tahun_akademik_id' => $lain->id, 'dosen_id' => $d->id, 'mata_kuliah' => 'MK Lama', 'sks' => 2, 'prodi' => 'X']);

        $this->assertNotContains($d->id, array_column($this->susun()['dosen'], 'id'));
        $this->assertContains($d->id, array_column(app(RekapSksService::class)->susun($lain)['dosen'], 'id'));
    }

    public function test_beban_tambahan_tidak_valid_ditolak(): void
    {
        $d = $this->dosenBaru('Rekap Tolak, S.Kom.');
        $sah = ['tahun_akademik_id' => $this->ta->id, 'mata_kuliah' => 'MK', 'sks' => 2, 'prodi' => 'PBING'];
        $this->from(route('admin.dosen.show', $d));

        foreach ([['sks', 0], ['sks', 13], ['sks', ''], ['mata_kuliah', ''], ['prodi', ''], ['tahun_akademik_id', 99999], ['jumlah_peserta', -1], ['jumlah_peserta', 'abc']] as [$kolom, $nilai]) {
            $this->post(route('admin.beban-tambahan.store', $d), array_replace($sah, [$kolom => $nilai]))->assertSessionHasErrorsIn('beban', $kolom);
        }
        $this->assertSame(0, BebanTambahan::count());
    }

    public function test_dosen_dengan_beban_tambahan_tidak_bisa_dihapus(): void
    {
        $d = $this->dosenBaru('Rekap Hapus, S.Kom.');
        BebanTambahan::create(['tahun_akademik_id' => $this->ta->id, 'dosen_id' => $d->id, 'mata_kuliah' => 'MK', 'sks' => 2, 'prodi' => 'X']);

        $this->delete(route('admin.dosen.destroy', $d))->assertSessionHas('error');

        $this->assertDatabaseHas('dosen', ['id' => $d->id]);
    }

    // ---------- Halaman ----------

    public function test_halaman_rekap_menampilkan_ringkasan_dan_menu(): void
    {
        $d = $this->dosenBaru('Rekap Halaman, S.Kom.', ['jabatan_struktural_id' => JabatanStruktural::where('nama', 'Dekan')->value('id')]);
        $this->sisip('MK Halaman', $d, $this->kA, 1, '07:30:00', '10:00:00', 'published', null, 6);

        $this->get(route('admin.rekap-sks.index'))->assertOk()
            ->assertSee('Rekap SKS Dosen')->assertSee('Rekap Halaman, S.Kom.')->assertSee('DEKAN')->assertSee('+3')
            ->assertSee('Unduh Excel')->assertSee('href="' . route('admin.rekap-sks.index') . '"', false);
    }

    public function test_halaman_kosong_tanpa_tombol_unduh(): void
    {
        $this->get(route('admin.rekap-sks.index'))->assertOk()->assertSee('Belum ada jadwal resmi')->assertDontSee('Unduh Excel');
    }

    public function test_tahun_akademik_dapat_dipilih_dan_nilai_asing_diabaikan(): void
    {
        $lain = TahunAkademik::create(['kode' => '2025/2026', 'periode' => 'genap', 'is_aktif' => false]);

        $this->get(route('admin.rekap-sks.index', ['tahun_akademik_id' => $lain->id]))->assertOk()->assertSee('2025/2026 Genap');
        $this->get(route('admin.rekap-sks.index', ['tahun_akademik_id' => 99999]))->assertOk();       // kembali ke periode aktif
        $this->get(route('admin.rekap-sks.index', ['status' => 'ngawur']))->assertSessionHasErrors('status');
    }

    // ---------- Berkas Excel ----------

    public function test_ekspor_excel_mengikuti_format_rekap(): void
    {
        $d = $this->dosenBaru('Ehkar Genox, S.Pd., M.Pd.', ['kualifikasi' => 'S2', 'kode_status' => 'DTY', 'jabatan_fungsional' => 'Lektor']);
        $this->sisip('Elektronika Digital', $d, $this->kA, 1, '07:30:00', '09:00:00', 'published', null, 2);
        $this->sisip('Keamanan Komputer', $d, $this->kB, 2, '07:30:00', '09:00:00', 'published', null, 2);
        $dekan = $this->dosenBaru('Toxyer, S.Kom., M.Pd.', ['kualifikasi' => 'S2', 'kode_status' => 'DTY', 'jabatan_fungsional' => 'Lektor', 'jabatan_struktural_id' => JabatanStruktural::where('nama', 'Dekan')->value('id')]);
        $this->sisip('Pemrograman Web', $dekan, $this->kC, 3, '07:30:00', '09:00:00', 'published', null, 3);

        $resp = $this->get(route('admin.rekap-sks.ekspor'))->assertOk();
        $this->assertStringContainsString('rekap-sks-dosen-2026-2027-ganjil.xlsx', $resp->headers->get('content-disposition'));
        $s = $this->bukaExcel($resp->streamedContent());

        $this->assertSame('REKAP SKS DOSEN PROGRAM STUDI INFORMATIKA', $s->getCell('A1')->getValue());
        $this->assertSame('SEMESTER GANJIL TAHUN AKADEMIK 2026/2027', $s->getCell('A2')->getValue());
        $this->assertSame(['NO', 'NAMA DOSEN', 'KUALIFIKASI', 'STATUS', 'JABATAN FUNGSIONAL', 'JABATAN STRUKTURAL', 'SKS WAJIB', 'MATA KULIAH YANG DIAMPUH', 'KELAS', 'JUMLAH PESERTA', 'SKS MK', 'PRODI', 'TOTAL SKS', 'BEBAN LEBIH'],
            array_map(fn ($k) => $s->getCell($k . '4')->getValue(), range('A', 'N')));

        // Blok pertama: baris 5-6, total di baris 7
        $this->assertEquals(['Ehkar Genox, S.Pd., M.Pd.', 'S2', 'DTY', 'LEKTOR', '-', 12], array_map(fn ($k) => $s->getCell($k . '5')->getValue(), ['B', 'C', 'D', 'E', 'F', 'G']));
        $this->assertEquals(['Elektronika Digital', '3A', 30, 2, 'INFORMATIKA'], array_map(fn ($k) => $s->getCell($k . '5')->getValue(), ['H', 'I', 'J', 'K', 'L']));
        $this->assertSame('Keamanan Komputer', $s->getCell('H6')->getValue());
        $this->assertSame(['TOTAL ', '2 Mata kuliah'], [$s->getCell('G7')->getValue(), $s->getCell('H7')->getValue()]);
        $this->assertSame('=K7', $s->getCell('M5')->getValue());
        $this->assertSame('=M5-G5', $s->getCell('N5')->getValue());
        $this->assertEquals(4, $s->getCell('M5')->getCalculatedValue());
        $this->assertEquals(-8, $s->getCell('N5')->getCalculatedValue());
        $this->assertEquals('2 Kelas', $s->getCell('I7')->getCalculatedValue());
        $this->assertContains('B5:B6', array_values($s->getMergeCells()));
        $this->assertContains('N5:N6', array_values($s->getMergeCells()));

        // Blok kedua mulai tepat setelah baris TOTAL blok pertama
        $this->assertEquals([2, 'Toxyer, S.Kom., M.Pd.', 'DEKAN', 3], [$s->getCell('A8')->getValue(), $s->getCell('B8')->getValue(), $s->getCell('F8')->getValue(), $s->getCell('G8')->getValue()]);
        $this->assertEquals(0, $s->getCell('N8')->getCalculatedValue());
        $this->assertSame('landscape', $s->getPageSetup()->getOrientation());
    }

    public function test_ekspor_memuat_beban_tambahan_dan_teks_berawalan_sama_dengan_tidak_dijalankan_sebagai_rumus(): void
    {
        $d = $this->dosenBaru('Rekap Aman, S.Kom.');
        $this->post(route('admin.beban-tambahan.store', $d), ['tahun_akademik_id' => $this->ta->id, 'mata_kuliah' => '=1+1', 'sks' => 2, 'prodi' => 'PASCA PMAT']);

        $s = $this->bukaExcel($this->get(route('admin.rekap-sks.ekspor'))->streamedContent());

        $this->assertSame('=1+1', $s->getCell('H5')->getValue());
        $this->assertSame('s', $s->getCell('H5')->getDataType());                 // tetap teks
        $this->assertSame('PASCA PMAT', $s->getCell('L5')->getValue());
    }

    public function test_ekspor_tercatat_di_riwayat_aktivitas(): void
    {
        $this->sisip('MK Log', $this->dosen, $this->kA, 1, '07:30:00', '09:00:00', 'published');

        $this->get(route('admin.rekap-sks.ekspor'))->assertOk();

        $this->assertTrue(ActivityLog::where('aksi', 'ekspor')->where('deskripsi', 'like', 'Mengekspor Rekap SKS Dosen%')->exists());
    }

    // ---------- Pengelompokan per kategori dosen (10B-4) ----------

    /** @return array{0:Dosen,1:Dosen,2:Dosen,3:Dosen} tetap prodi, tetap luar prodi, luar biasa, belum berkategori */
    private function empatKategori(): array
    {
        $prodi = $this->dosenBaru('Zainal, S.Kom.', ['kategori' => 'tetap_prodi']);
        $luarProdi = $this->dosenBaru('Budi, S.Kom.', ['kategori' => 'tetap_luar_prodi']);
        $luarBiasa = $this->dosenBaru('Ahmad, S.Kom.', ['kategori' => 'luar_biasa']);
        $kosong = $this->dosenBaru('Citra, S.Kom.');
        $this->sisip('MK Luar Biasa', $luarBiasa, $this->kA, 1, '07:30:00', '09:00:00', 'published', null, 2);
        $this->sisip('MK Kosong', $kosong, $this->kB, 2, '07:30:00', '09:00:00', 'published', null, 2);
        $this->sisip('MK Prodi', $prodi, $this->kC, 3, '07:30:00', '09:00:00', 'published', null, 2);
        $this->sisip('MK Luar Prodi', $luarProdi, $this->kA, 4, '07:30:00', '09:00:00', 'published', null, 2);

        return [$prodi, $luarProdi, $luarBiasa, $kosong];
    }

    public function test_dosen_diurutkan_per_kategori_lalu_nama(): void
    {
        [$prodi, $luarProdi, $luarBiasa, $kosong] = $this->empatKategori();
        $prodi2 = $this->dosenBaru('Yusuf, S.Kom.', ['kategori' => 'tetap_prodi']);
        $this->sisip('MK Prodi 2', $prodi2, $this->kB, 5, '07:30:00', '09:00:00', 'published', null, 2);

        $this->assertSame([$prodi2->id, $prodi->id, $luarProdi->id, $luarBiasa->id, $kosong->id], array_column($this->susun()['dosen'], 'id'));
    }

    public function test_ekspor_excel_memberi_label_di_awal_tiap_kategori(): void
    {
        $this->empatKategori();

        $s = $this->bukaExcel($this->get(route('admin.rekap-sks.ekspor'))->streamedContent());

        $this->assertSame('DOSEN TETAP PRODI', $s->getCell('A5')->getValue());
        $this->assertSame('Zainal, S.Kom.', $s->getCell('B6')->getValue());
        $this->assertSame('TOTAL ', $s->getCell('G7')->getValue());
        $this->assertSame('DOSEN TETAP DI LUAR PRODI', $s->getCell('A8')->getValue());
        $this->assertSame('Budi, S.Kom.', $s->getCell('B9')->getValue());
        $this->assertSame('DOSEN LUAR BIASA', $s->getCell('A11')->getValue());
        $this->assertSame('Ahmad, S.Kom.', $s->getCell('B12')->getValue());
        $this->assertSame('KATEGORI BELUM DIISI', $s->getCell('A14')->getValue());
        $this->assertSame('Citra, S.Kom.', $s->getCell('B15')->getValue());
        $this->assertContains('A5:N5', array_values($s->getMergeCells()));
        $this->assertContains('A14:N14', array_values($s->getMergeCells()));
    }

    public function test_nomor_urut_mulai_dari_satu_di_tiap_kategori_dan_rumus_mengikuti_baris(): void
    {
        $this->empatKategori();

        $s = $this->bukaExcel($this->get(route('admin.rekap-sks.ekspor'))->streamedContent());

        $this->assertEquals([1, 1, 1, 1], [$s->getCell('A6')->getValue(), $s->getCell('A9')->getValue(), $s->getCell('A12')->getValue(), $s->getCell('A15')->getValue()]);
        $this->assertSame('=K7', $s->getCell('M6')->getValue());
        $this->assertSame('=M9-G9', $s->getCell('N9')->getValue());
        $this->assertEquals(2, $s->getCell('M12')->getCalculatedValue());
    }

    public function test_kategori_belum_diisi_tidak_diberi_label_bila_semua_dosen_belum_berkategori(): void
    {
        $d = $this->dosenBaru('Tanpa Kategori, S.Kom.');
        $this->sisip('MK Polos', $d, $this->kA, 1, '07:30:00', '09:00:00', 'published', null, 2);

        $s = $this->bukaExcel($this->get(route('admin.rekap-sks.ekspor'))->streamedContent());

        $this->assertSame('Tanpa Kategori, S.Kom.', $s->getCell('B5')->getValue());       // tata letak lama, tanpa baris label
        $this->assertEquals(1, $s->getCell('A5')->getValue());                            // nomor, bukan label
        $this->assertNotContains('A5:N5', array_values($s->getMergeCells()));
    }

    public function test_label_hanya_untuk_kategori_yang_punya_dosen(): void
    {
        $luarBiasa = $this->dosenBaru('Hanya Luar Biasa, S.Kom.', ['kategori' => 'luar_biasa']);
        $this->sisip('MK LB', $luarBiasa, $this->kA, 1, '07:30:00', '09:00:00', 'published', null, 2);

        $s = $this->bukaExcel($this->get(route('admin.rekap-sks.ekspor'))->streamedContent());

        $this->assertSame('DOSEN LUAR BIASA', $s->getCell('A5')->getValue());
        $this->assertSame('Hanya Luar Biasa, S.Kom.', $s->getCell('B6')->getValue());
        $this->assertNotSame('DOSEN TETAP PRODI', $s->getCell('A5')->getValue());
    }

    public function test_halaman_menampilkan_label_kategori_berurutan(): void
    {
        $this->empatKategori();

        $this->get(route('admin.rekap-sks.index'))->assertOk()->assertSeeInOrder([
            'DOSEN TETAP PRODI', 'Zainal, S.Kom.',
            'DOSEN TETAP DI LUAR PRODI', 'Budi, S.Kom.',
            'DOSEN LUAR BIASA', 'Ahmad, S.Kom.',
            'KATEGORI BELUM DIISI', 'Citra, S.Kom.',
        ]);
    }

    public function test_halaman_tanpa_dosen_berkategori_tidak_menampilkan_label(): void
    {
        $d = $this->dosenBaru('Polos Halaman, S.Kom.');
        $this->sisip('MK Polos', $d, $this->kA, 1, '07:30:00', '09:00:00', 'published', null, 2);

        $this->get(route('admin.rekap-sks.index'))->assertOk()->assertSee('Polos Halaman, S.Kom.')->assertDontSee('KATEGORI BELUM DIISI');
    }

    // ---------- Akses ----------

    public function test_hanya_admin_boleh_mengakses(): void
    {
        $d = $this->dosenBaru('Rekap Akses, S.Kom.');
        $b = BebanTambahan::create(['tahun_akademik_id' => $this->ta->id, 'dosen_id' => $d->id, 'mata_kuliah' => 'MK', 'sks' => 2, 'prodi' => 'X']);

        auth()->logout();
        $this->get(route('admin.rekap-sks.index'))->assertRedirect(route('login'));
        $this->get(route('admin.rekap-sks.ekspor'))->assertRedirect(route('login'));

        $this->actingAs($this->akun('dosen', 'dosen-uji'));
        $this->get(route('admin.rekap-sks.index'))->assertForbidden();
        $this->get(route('admin.rekap-sks.ekspor'))->assertForbidden();
        $this->post(route('admin.beban-tambahan.store', $d), ['tahun_akademik_id' => $this->ta->id, 'mata_kuliah' => 'MK', 'sks' => 2, 'prodi' => 'X'])->assertForbidden();
        $this->delete(route('admin.beban-tambahan.destroy', $b))->assertForbidden();

        $this->assertSame(1, BebanTambahan::count());
    }
}
