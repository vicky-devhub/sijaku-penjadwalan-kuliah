<?php

namespace Tests\Feature\Tahap10F;

use App\Models\ActivityLog;
use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\MataKuliah;
use App\Models\PengajuanJadwal;
use App\Models\Penugasan;
use App\Models\Ruangan;
use App\Models\User;
use App\Services\LaporanMonitoringService;
use Illuminate\Support\Facades\Route;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10F: laporan monitoring pimpinan (beban SKS, ruangan, belum terjadwal, pengajuan), hanya baca dan dapat diunduh. */
class LaporanMonitoringTest extends TahapTujuhTestCase
{
    private User $pimpinan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pimpinan = $this->akun('pimpinan', 'wr-lap');
        $this->pimpinan->update(['jabatan' => 'Dekan']);
    }

    private function dosenBaru(string $nama, ?int $wajib = null): Dosen
    {
        return Dosen::create(['nama_lengkap' => $nama, 'nama_kunci' => Dosen::buatNamaKunci($nama), 'sks_wajib_khusus' => $wajib]);
    }

    private function penugasanTanpaJadwal(string $nama): Penugasan
    {
        $mk = MataKuliah::create(['nama' => $nama, 'nama_kunci' => strtolower($nama) . 'x', 'sks' => 2]);

        return Penugasan::create(['tahun_akademik_id' => $this->ta->id, 'mata_kuliah_id' => $mk->id, 'dosen_id' => $this->dosen->id]);
    }

    private function data(array $status = ['published']): array
    {
        return app(LaporanMonitoringService::class)->susun($this->ta, $status);
    }

    // ---------- Layanan ----------

    public function test_pemakaian_ruangan_dihitung_dari_jam_dan_ruangan_kosong_tetap_tampil(): void
    {
        $this->sisip('MK A', $this->dosen, $this->kA, 1, '07:00:00', '10:00:00', 'published');   // 3 jam pada R1

        $r = collect($this->data()['ruangan']['baris'])->keyBy('kode');

        $this->assertSame(1, $r['R1']['sesi']);
        $this->assertEquals(3.0, $r['R1']['jam']);
        $this->assertSame(4, $r['R1']['persen']);           // 180 / 4140
        $this->assertSame(0, $r['LAB1']['sesi']);
        $this->assertSame(1, $this->data()['ruangan']['terpakai']);
        $this->assertSame(1, $this->data()['ruangan']['kosong']);
    }

    public function test_ruangan_nonaktif_tidak_dihitung(): void
    {
        Ruangan::create(['kode' => 'OFF', 'nama' => 'Ruang Mati', 'jenis' => 'kelas', 'is_aktif' => false]);

        $this->assertNotContains('OFF', array_column($this->data()['ruangan']['baris'], 'kode'));
    }

    public function test_angka_mengikuti_status_yang_dipilih_dan_draf_tidak_pernah_dihitung(): void
    {
        $this->sisip('MK Terbit', $this->dosen, $this->kA, 1, '07:00:00', '09:00:00', 'published');
        $this->sisip('MK Ditinjau', $this->dosen, $this->kB, 2, '07:00:00', '09:00:00', 'under_review');
        $this->sisip('MK Draf', $this->dosen, $this->kC, 3, '07:00:00', '09:00:00', 'draft');

        $this->assertSame(1, $this->data(['published'])['jadwal']['total']);
        $this->assertSame(2, $this->data(['published', 'under_review', 'approved'])['jadwal']['total']);
    }

    public function test_beban_lebih_dan_kurang_dipisah_menurut_sks_wajib(): void
    {
        $lebih = $this->dosenBaru('Dosen Lebih', 2);
        $kurang = $this->dosenBaru('Dosen Kurang', 12);
        $this->sisip('MK L', $lebih, $this->kA, 1, '07:00:00', '09:00:00', 'published', null, 3);
        $this->sisip('MK K', $kurang, $this->kB, 2, '07:00:00', '09:00:00', 'published', null, 3);

        $b = $this->data()['beban'];

        $this->assertSame(1, $b['lebih']);
        $this->assertSame(1, $b['kurang']);
        $this->assertSame('Dosen Lebih', $b['daftarLebih'][0]['nama']);
        $this->assertSame(1, $b['daftarLebih'][0]['beban']);
        $this->assertSame(-9, $b['daftarKurang'][0]['beban']);
    }

    public function test_penugasan_dan_kelas_belum_terjadwal(): void
    {
        $this->sisip('MK Ada', $this->dosen, $this->kA, 1, '07:00:00', '09:00:00', 'published');
        $this->penugasanTanpaJadwal('MK Belum');
        $this->sisip('MK Hanya Draf', $this->dosen, $this->kB, 2, '07:00:00', '09:00:00', 'draft');

        $belum = $this->data()['belum'];

        $this->assertEqualsCanonicalizing(['MK Belum', 'MK Hanya Draf'], array_column($belum['penugasan'], 'mk'));
        $this->assertEqualsCanonicalizing(['Informatika 3B', 'Informatika 3C'], array_column($belum['kelas'], 'kelas'));
    }

    public function test_status_pengajuan_dihitung_per_status_dan_hanya_periode_ini(): void
    {
        foreach (['menunggu', 'disetujui', 'disetujui', 'ditolak'] as $s) {
            PengajuanJadwal::create(['tahun_akademik_id' => $this->ta->id, 'semester' => 3, 'status' => $s, 'jumlah_jadwal' => 2]);
        }

        $p = $this->data()['pengajuan'];

        $this->assertSame([1, 2, 1, 0], [$p['menunggu'], $p['disetujui'], $p['ditolak'], $p['dibatalkan']]);
        $this->assertCount(4, $p['daftar']);
    }

    public function test_lembar_excel_memuat_lima_bagian(): void
    {
        $lembar = app(LaporanMonitoringService::class)->lembar($this->data());

        $this->assertSame(['Ringkasan', 'Beban SKS', 'Ruangan', 'Belum Terjadwal', 'Pengajuan'], array_keys($lembar));
    }

    // ---------- Halaman ----------

    public function test_pimpinan_melihat_halaman_dengan_tombol_unduh(): void
    {
        $this->sisip('MK Tampil', $this->dosen, $this->kA, 1, '07:00:00', '09:00:00', 'published');
        $this->penugasanTanpaJadwal('MK Menunggu Jadwal');

        $this->actingAs($this->pimpinan)->get(route('pimpinan.laporan.index'))->assertOk()
            ->assertSee('Laporan Monitoring')->assertSee('MK Menunggu Jadwal')
            ->assertSee(route('pimpinan.laporan.pdf', ['tahun_akademik_id' => $this->ta->id]), false)
            ->assertSee(route('pimpinan.laporan.ekspor', ['tahun_akademik_id' => $this->ta->id]), false)
            ->assertDontSee('BELUM RESMI');
    }

    public function test_tampilan_belum_resmi_memberi_penanda_dan_ikut_menghitung_peninjauan(): void
    {
        $this->sisip('MK Ditinjau', $this->dosen, $this->kA, 1, '07:00:00', '09:00:00', 'under_review');

        $this->actingAs($this->pimpinan)->get(route('pimpinan.laporan.index'))->assertOk()->assertSee('MK Ditinjau');   // belum terjadwal pada tampilan resmi
        $this->get(route('pimpinan.laporan.index', ['tampil' => 'peninjauan']))->assertOk()->assertSee('BELUM RESMI')->assertDontSee('MK Ditinjau');
    }

    public function test_menu_pimpinan_memuat_laporan(): void
    {
        $this->actingAs($this->pimpinan)->get(route('pimpinan.dashboard'))->assertOk()->assertSee(route('pimpinan.laporan.index'), false);
    }

    public function test_masukan_tidak_sah_ditolak_dan_tahun_tak_dikenal_kembali_ke_aktif(): void
    {
        $this->actingAs($this->pimpinan);

        $this->get(route('pimpinan.laporan.index', ['tampil' => 'draft']))->assertSessionHasErrors('tampil');
        $this->get(route('pimpinan.laporan.index', ['tahun_akademik_id' => 99999]))->assertOk()->assertSee($this->ta->nama_lengkap);
    }

    // ---------- Unduhan ----------

    public function test_unduh_excel_berisi_lima_lembar_dan_tercatat(): void
    {
        $this->sisip('MK Excel', $this->dosen, $this->kA, 1, '07:00:00', '09:00:00', 'published');

        $r = $this->actingAs($this->pimpinan)->get(route('pimpinan.laporan.ekspor'))->assertOk();

        $this->assertStringContainsString('laporan-monitoring-2026-2027-ganjil.xlsx', $r->headers->get('content-disposition'));
        $buku = IOFactory::load($r->baseResponse->getFile()->getPathname());
        $this->assertSame(['Ringkasan', 'Beban SKS', 'Ruangan', 'Belum Terjadwal', 'Pengajuan'], $buku->getSheetNames());
        $this->assertTrue(ActivityLog::where('aksi', 'ekspor')->where('user_id', $this->pimpinan->id)->where('deskripsi', 'like', 'Mengekspor Laporan Monitoring%')->exists());
    }

    public function test_unduh_pdf_bawaan_dan_belum_resmi(): void
    {
        $this->sisip('MK Pdf', $this->dosen, $this->kA, 1, '07:00:00', '09:00:00', 'under_review');
        $this->actingAs($this->pimpinan);

        $r = $this->get(route('pimpinan.laporan.pdf'))->assertOk();
        $this->assertStringContainsString('laporan-monitoring-2026-2027-ganjil.pdf', $r->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());

        $r2 = $this->get(route('pimpinan.laporan.pdf', ['tampil' => 'semua']))->assertOk();
        $this->assertStringContainsString('laporan-monitoring-belum-resmi-2026-2027-ganjil.pdf', $r2->headers->get('content-disposition'));
        $this->assertTrue(ActivityLog::where('user_id', $this->pimpinan->id)->where('deskripsi', 'like', 'Mengekspor PDF Laporan Monitoring%BELUM RESMI%')->exists());
    }

    public function test_view_pdf_memuat_penanda_dan_bagian_laporan(): void
    {
        $html = view('pimpinan.laporan.pdf', [
            'ta' => $this->ta, 'laporan' => $this->data(), 'tanggal' => '8 Desember 2026', 'penanda' => 'BELUM RESMI: uji',
        ])->render();

        $this->assertStringContainsString('BELUM RESMI: uji', $html);
        foreach (['Beban SKS dosen', 'Pemakaian ruangan', 'Belum terjadwal', 'Status pengajuan jadwal'] as $bagian) {
            $this->assertStringContainsString($bagian, $html);
        }
    }

    // ---------- Akses ----------

    public function test_hak_akses_dan_hanya_baca(): void
    {
        foreach (['index', 'ekspor', 'pdf'] as $r) {
            $this->get(route("pimpinan.laporan.$r"))->assertRedirect(route('login'));
            $this->assertSame(['GET', 'HEAD'], Route::getRoutes()->getByName("pimpinan.laporan.$r")->methods());
        }
        foreach ([$this->admin, $this->akun('dosen', 'dsn-lap'), $this->akun('mahasiswa', 'mhs-lap')] as $u) {
            $this->actingAs($u)->get(route('pimpinan.laporan.index'))->assertForbidden();
            $this->actingAs($u)->get(route('pimpinan.laporan.pdf'))->assertForbidden();
        }
    }

    public function test_tanpa_tahun_akademik_menampilkan_kosong(): void
    {
        \App\Models\TahunAkademik::query()->delete();

        $this->actingAs($this->pimpinan)->get(route('pimpinan.laporan.index'))->assertOk()->assertSee('Belum ada tahun akademik');
        $this->get(route('pimpinan.laporan.pdf'))->assertRedirect(route('pimpinan.laporan.index'));
    }
}
