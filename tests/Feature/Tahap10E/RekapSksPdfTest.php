<?php

namespace Tests\Feature\Tahap10E;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\User;
use App\Services\RekapSksService;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10E-2: PDF resmi Rekap SKS Dosen (admin dan pimpinan). */
class RekapSksPdfTest extends TahapTujuhTestCase
{
    private User $pimpinan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pimpinan = $this->akun('pimpinan', 'wr-pdf');
        $this->pimpinan->update(['jabatan' => 'Dekan']);
    }

    private function dosenBaru(string $nama, ?string $kategori = null): Dosen
    {
        return Dosen::create(['nama_lengkap' => $nama, 'nama_kunci' => Dosen::buatNamaKunci($nama), 'kategori' => $kategori]);
    }

    /** Render view PDF langsung agar isinya dapat diperiksa (berkas PDF terkompresi). */
    private function html(?string $penanda = null, array $f = []): string
    {
        $susunan = app(RekapSksService::class)->susun($this->ta, $f);

        return view('admin.rekap-sks.pdf', [
            'ta' => $this->ta, 'dosen' => $susunan['dosen'], 'ringkasan' => $susunan['ringkasan'],
            'judul' => RekapSksService::judul(), 'subjudul' => RekapSksService::subjudul($this->ta), 'tanggal' => '8 Desember 2026',
            'pejabat' => ['dekan_nama' => 'Dr. Dekan Uji', 'dekan_nidn' => '1111', 'kaprodi_nama' => 'Kaprodi Uji, M.Kom.', 'kaprodi_nidn' => '2222'],
            'penanda' => $penanda,
        ])->render();
    }

    // ---------- Unduhan ----------

    public function test_admin_mengunduh_pdf_dan_tercatat(): void
    {
        $this->sisip('MK Pdf', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');

        $r = $this->actingAs($this->admin)->get(route('admin.rekap-sks.pdf'))->assertOk();

        $this->assertStringContainsString('rekap-sks-dosen-2026-2027-ganjil.pdf', $r->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertTrue(ActivityLog::where('aksi', 'ekspor')->where('user_id', $this->admin->id)->where('deskripsi', 'like', 'Mengekspor PDF Rekap SKS Dosen%')->exists());
    }

    public function test_pimpinan_mengunduh_pdf_bawaan_dan_belum_resmi(): void
    {
        $this->sisip('MK Terbit', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->sisip('MK Ditinjau', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'under_review');
        $this->actingAs($this->pimpinan);

        $r = $this->get(route('pimpinan.rekap-sks.pdf'))->assertOk();
        $this->assertStringContainsString('rekap-sks-dosen-2026-2027-ganjil.pdf', $r->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $r2 = $this->get(route('pimpinan.rekap-sks.pdf', ['tampil' => 'semua']))->assertOk();
        $this->assertStringContainsString('rekap-sks-dosen-belum-resmi-2026-2027-ganjil.pdf', $r2->headers->get('content-disposition'));
        $this->assertTrue(ActivityLog::where('user_id', $this->pimpinan->id)->where('deskripsi', 'like', 'Mengekspor PDF Rekap SKS Dosen%BELUM RESMI%')->exists());
    }

    public function test_nilai_tampil_tidak_sah_ditolak_pada_pdf_pimpinan(): void
    {
        $this->actingAs($this->pimpinan)->get(route('pimpinan.rekap-sks.pdf', ['tampil' => 'draft']))->assertSessionHasErrors('tampil');
    }

    public function test_hak_akses_pdf(): void
    {
        $this->actingAs($this->pimpinan)->get(route('admin.rekap-sks.pdf'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('pimpinan.rekap-sks.pdf'))->assertForbidden();

        foreach (['dosen', 'mahasiswa'] as $peran) {
            $this->actingAs($this->akun($peran, "$peran-pdf"));
            $this->get(route('admin.rekap-sks.pdf'))->assertForbidden();
            $this->get(route('pimpinan.rekap-sks.pdf'))->assertForbidden();
        }
    }

    public function test_tombol_unduh_pdf_tampil_hanya_bila_ada_data(): void
    {
        $this->actingAs($this->admin)->get(route('admin.rekap-sks.index'))->assertOk()->assertDontSee('Unduh PDF');

        $this->sisip('MK Tombol', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->get(route('admin.rekap-sks.index'))->assertOk()->assertSee('Unduh PDF')->assertSee(route('admin.rekap-sks.pdf', ['tahun_akademik_id' => $this->ta->id]), false);
        $this->actingAs($this->pimpinan)->get(route('pimpinan.rekap-sks.index'))->assertOk()->assertSee('Unduh PDF')->assertSee(route('pimpinan.rekap-sks.pdf', ['tahun_akademik_id' => $this->ta->id]), false);
    }

    // ---------- Isi dokumen ----------

    public function test_isi_pdf_memuat_kop_judul_data_total_dan_tanda_tangan(): void
    {
        $this->sisip('Struktur Data PDF', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published', null, 4);
        $this->sisip('Basis Data PDF', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'published', null, 2);

        $h = $this->html();

        $this->assertStringContainsString('REKAP SKS DOSEN PROGRAM STUDI', $h);
        $this->assertStringContainsString(RekapSksService::subjudul($this->ta), $h);
        $this->assertStringContainsString('Dosen Satu', $h);
        $this->assertStringContainsString('Struktur Data PDF', $h);
        $this->assertStringContainsString('Basis Data PDF', $h);
        $this->assertStringContainsString('TOTAL', $h);
        $this->assertStringContainsString('Dr. Dekan Uji', $h);
        $this->assertStringContainsString('Kaprodi Uji, M.Kom.', $h);
        $this->assertStringContainsString('8 Desember 2026', $h);
        $this->assertStringNotContainsString('BELUM RESMI', $h);
        $this->assertStringNotContainsString('KATEGORI BELUM DIISI', $h);   // tanpa dosen berkategori tidak ada label kelompok
        $this->assertStringContainsString('rowspan="3"', $h);   // 2 baris mata kuliah + 1 baris TOTAL
    }

    public function test_dosen_dikelompokkan_dengan_label_seperti_excel(): void
    {
        $luarBiasa = $this->dosenBaru('Zaki Luar Biasa, S.T.', 'luar_biasa');
        $tetap = $this->dosenBaru('Budi Tetap, M.Kom.', 'tetap_prodi');
        $luarProdi = $this->dosenBaru('Citra Luar Prodi, M.T.', 'tetap_luar_prodi');
        $this->sisip('MK Zaki', $luarBiasa, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Budi', $tetap, $this->kB, 2, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Citra', $luarProdi, $this->kC, 3, '07:30:00', '09:00:00', 'published');

        $h = $this->html();

        $p1 = strpos($h, 'DOSEN TETAP PRODI');
        $p2 = strpos($h, 'DOSEN TETAP DI LUAR PRODI');
        $p3 = strpos($h, 'DOSEN LUAR BIASA');
        $this->assertNotFalse($p1);
        $this->assertTrue($p1 < $p2 && $p2 < $p3, 'urutan label kelompok');
        $this->assertTrue(strpos($h, 'Budi Tetap') < strpos($h, 'Citra Luar Prodi') && strpos($h, 'Citra Luar Prodi') < strpos($h, 'Zaki Luar Biasa'));
    }

    public function test_beban_lebih_dan_kurang_tampil_pada_kolom_beban(): void
    {
        $d = $this->dosenBaru('Beban Uji, M.Kom.');
        $d->update(['sks_wajib_khusus' => 10]);
        $this->sisip('MK Besar', $d, $this->kA, 1, '07:30:00', '10:00:00', 'published', null, 14);

        $susunan = app(RekapSksService::class)->susun($this->ta);
        $this->assertSame(4, $susunan['dosen'][0]['beban']);
        $this->assertStringContainsString('<td class="c m" rowspan="2">4</td>', $this->html());
    }

    public function test_penanda_belum_resmi_dan_filter_status_pada_isi(): void
    {
        $this->sisip('MK Terbit', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->sisip('MK Ditinjau', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'under_review');

        $resmi = $this->html(null, ['status' => ['published']]);
        $this->assertStringContainsString('MK Terbit', $resmi);
        $this->assertStringNotContainsString('MK Ditinjau', $resmi);

        $semua = $this->html('BELUM RESMI: jadwal belum dipublikasikan', ['status' => ['published', 'under_review', 'approved']]);
        $this->assertStringContainsString('MK Ditinjau', $semua);
        $this->assertStringContainsString('BELUM RESMI: jadwal belum dipublikasikan', $semua);
    }

    public function test_tanpa_data_menampilkan_keterangan_dan_nama_aman_dari_html(): void
    {
        $this->assertStringContainsString('Tidak ada data dosen', $this->html());

        $d = $this->dosenBaru('<b>Injeksi</b>, M.Kom.');
        $this->sisip('MK <i>Uji</i>', $d, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $h = $this->html();
        $this->assertStringNotContainsString('<b>Injeksi</b>', $h);
        $this->assertStringContainsString('&lt;b&gt;Injeksi&lt;/b&gt;', $h);
    }
}
