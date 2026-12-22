<?php

namespace Tests\Feature\Tahap10E;

use App\Models\Dosen;
use App\Models\User;
use App\Support\TampilanJadwalPimpinan;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10E-1: pimpinan dapat memilih melihat jadwal yang sedang ditinjau (BELUM RESMI); draf tidak pernah tampil. */
class TampilanJadwalPimpinanTest extends TahapTujuhTestCase
{
    private User $pimpinan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pimpinan = $this->akun('pimpinan', 'wr-10e');
        $this->pimpinan->update(['jabatan' => 'Dekan']);
        $this->dosen->update(['sks_wajib_khusus' => 12]);

        $this->sisip('MK Terbit', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->sisip('MK Ditinjau', $this->dosen, $this->kB, 2, '07:30:00', '10:00:00', 'under_review');
        $this->sisip('MK Disetujui', $this->dosen, $this->kC, 3, '07:30:00', '10:00:00', 'approved');
        $this->sisip('MK Draf Rahasia', $this->dosen, $this->kA, 4, '07:30:00', '10:00:00', 'draft');
        $this->actingAs($this->pimpinan);
    }

    private function bukaExcel($respons)
    {
        return IOFactory::load($respons->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    // ---------- Kelas bantu ----------

    public function test_pilihan_tampilan_dan_nilai_tidak_sah_jatuh_ke_bawaan(): void
    {
        $this->assertSame('resmi', TampilanJadwalPimpinan::kunci(null));
        $this->assertSame('resmi', TampilanJadwalPimpinan::kunci('ngawur'));
        $this->assertSame('peninjauan', TampilanJadwalPimpinan::kunci('peninjauan'));
        $this->assertSame(['published'], TampilanJadwalPimpinan::status(null));
        $this->assertSame(['under_review', 'approved'], TampilanJadwalPimpinan::status('peninjauan'));
        $this->assertSame(['peninjauan', 'semua'], array_keys(TampilanJadwalPimpinan::opsiTambahan()));
        $this->assertFalse(TampilanJadwalPimpinan::belumResmi('resmi'));
        $this->assertTrue(TampilanJadwalPimpinan::belumResmi('semua'));
        foreach (TampilanJadwalPimpinan::PILIHAN as $p) {
            $this->assertNotContains('draft', $p['status']);
        }
    }

    // ---------- Jadwal Dosen ----------

    public function test_jadwal_dosen_bawaan_hanya_published_tanpa_banner(): void
    {
        $this->get(route('pimpinan.jadwal-dosen.index'))->assertOk()
            ->assertSee('MK Terbit')->assertDontSee('MK Ditinjau')->assertDontSee('MK Disetujui')->assertDontSee('MK Draf Rahasia')
            ->assertDontSee('BELUM RESMI');
    }

    public function test_jadwal_dosen_dalam_peninjauan_dengan_penanda_dan_kolom_status(): void
    {
        $this->get(route('pimpinan.jadwal-dosen.index', ['tampil' => 'peninjauan']))->assertOk()
            ->assertSee('MK Ditinjau')->assertSee('MK Disetujui')->assertDontSee('MK Terbit')->assertDontSee('MK Draf Rahasia')
            ->assertSee('BELUM RESMI')->assertSee('Under Review')->assertSee('Approved');
    }

    public function test_jadwal_dosen_semua_memuat_tiga_status_tanpa_draf(): void
    {
        $this->get(route('pimpinan.jadwal-dosen.index', ['tampil' => 'semua']))->assertOk()
            ->assertSee('MK Terbit')->assertSee('MK Ditinjau')->assertSee('MK Disetujui')->assertDontSee('MK Draf Rahasia')
            ->assertSee('BELUM RESMI')->assertSee('Published');
    }

    public function test_jadwal_dosen_satu_dosen_menampilkan_status_dan_penanda(): void
    {
        $this->get(route('pimpinan.jadwal-dosen.index', ['tampil' => 'peninjauan', 'dosen_id' => $this->dosen->id]))->assertOk()
            ->assertSee('MK Ditinjau')->assertSee('Under Review')->assertSee('BELUM RESMI')->assertDontSee('MK Draf Rahasia');
    }

    public function test_nilai_tampil_tidak_sah_ditolak_validasi(): void
    {
        $this->get(route('pimpinan.jadwal-dosen.index', ['tampil' => 'draft']))->assertSessionHasErrors('tampil');
        $this->get(route('pimpinan.jadwal-dosen.unduh', ['format' => 'xlsx', 'tampil' => 'draft']))->assertSessionHasErrors('tampil');
    }

    public function test_unduhan_bawaan_tidak_berubah(): void
    {
        $r = $this->get(route('pimpinan.jadwal-dosen.unduh', ['format' => 'xlsx']))->assertOk();

        $this->assertStringContainsString('jadwal-dosen-2026-2027-ganjil.xlsx', $r->headers->get('content-disposition'));
        $s = $this->bukaExcel($r);
        $this->assertSame('Jadwal Dosen', $s->getTitle());
        $this->assertSame('G', $s->getHighestColumn());   // 7 kolom, tanpa kolom status
    }

    public function test_unduhan_excel_belum_resmi_diberi_penanda_dan_kolom_status(): void
    {
        $r = $this->get(route('pimpinan.jadwal-dosen.unduh', ['format' => 'xlsx', 'tampil' => 'peninjauan', 'hari' => 2]))->assertOk();

        $this->assertStringContainsString('jadwal-dosen-belum-resmi-2026-2027-ganjil.xlsx', $r->headers->get('content-disposition'));
        $s = $this->bukaExcel($r);
        $this->assertSame('Jadwal Dosen BELUM RESMI', $s->getTitle());
        $this->assertSame('H', $s->getHighestColumn());
        $this->assertSame('STATUS', $s->getCell('H1')->getValue());
        $this->assertSame('Under Review', $s->getCell('H2')->getValue());
        $this->assertNull($s->getCell('A3')->getValue() ?: null);   // hanya satu sesi pada hari itu
    }

    public function test_unduhan_pdf_belum_resmi(): void
    {
        $r = $this->get(route('pimpinan.jadwal-dosen.unduh', ['format' => 'pdf', 'tampil' => 'semua']))->assertOk();

        $this->assertStringContainsString('jadwal-dosen-belum-resmi-2026-2027-ganjil.pdf', $r->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());
    }

    // ---------- Kalender ----------

    public function test_kalender_dengan_pilihan_peninjauan(): void
    {
        $this->get(route('pimpinan.kalender.index', ['kelas_id' => $this->kA->id]))->assertOk()
            ->assertSee('MK Terbit')->assertDontSee('BELUM RESMI');

        $this->get(route('pimpinan.kalender.index', ['kelas_id' => $this->kB->id, 'tampil' => 'peninjauan']))->assertOk()
            ->assertSee('MK Ditinjau')->assertSee('Under Review')->assertSee('BELUM RESMI');

        // draf tidak pernah tampil, apa pun pilihannya
        $this->get(route('pimpinan.kalender.index', ['kelas_id' => $this->kA->id, 'tampil' => 'semua']))->assertOk()
            ->assertSee('MK Terbit')->assertDontSee('MK Draf Rahasia');
    }

    public function test_kalender_nilai_tampil_ngawur_dianggap_bawaan(): void
    {
        $this->get(route('pimpinan.kalender.index', ['kelas_id' => $this->kB->id, 'tampil' => 'draft']))->assertOk()
            ->assertDontSee('MK Ditinjau')->assertDontSee('BELUM RESMI');
    }

    public function test_kalender_admin_tetap_memuat_draf(): void
    {
        $this->actingAs($this->admin)->get(route('admin.kalender.index', ['kelas_id' => $this->kA->id]))->assertOk()
            ->assertSee('MK Draf Rahasia')->assertDontSee('BELUM RESMI');
    }

    // ---------- Rekap SKS ----------

    public function test_rekap_pimpinan_bawaan_hanya_jadwal_dipublikasikan_dan_draf_tidak_dapat_dipaksa(): void
    {
        $r = $this->get(route('pimpinan.rekap-sks.index'))->assertOk();
        $this->assertSame(3, $r->viewData('rekap')['dosen'][0]['total']);
        $r->assertDontSee('BELUM RESMI');

        // parameter status ala admin diabaikan: draf tetap tidak ikut
        $r2 = $this->get(route('pimpinan.rekap-sks.index', ['status' => 'draft']))->assertOk();
        $this->assertSame(3, $r2->viewData('rekap')['dosen'][0]['total']);
    }

    public function test_rekap_pimpinan_semua_menghitung_peninjauan_dengan_banner(): void
    {
        $r = $this->get(route('pimpinan.rekap-sks.index', ['tampil' => 'semua']))->assertOk();

        $this->assertSame(9, $r->viewData('rekap')['dosen'][0]['total']);   // 3 mata kuliah x 3 SKS, tanpa draf
        $r->assertSee('BELUM RESMI');
    }

    public function test_tautan_unduh_rekap_membawa_pilihan_tampilan(): void
    {
        $this->get(route('pimpinan.rekap-sks.index'))->assertOk()
            ->assertSee(route('pimpinan.rekap-sks.ekspor', ['tahun_akademik_id' => $this->ta->id]), false);
        $this->get(route('pimpinan.rekap-sks.index', ['tampil' => 'semua']))->assertOk()
            ->assertSee(str_replace('&', '&amp;', route('pimpinan.rekap-sks.ekspor', ['tahun_akademik_id' => $this->ta->id, 'tampil' => 'semua'])), false);
    }

    public function test_unduhan_rekap_belum_resmi_diberi_penanda(): void
    {
        $r = $this->get(route('pimpinan.rekap-sks.ekspor', ['tampil' => 'semua']))->assertOk();

        $this->assertStringContainsString('rekap-sks-dosen-belum-resmi-2026-2027-ganjil.xlsx', $r->headers->get('content-disposition'));
        $berkas = tempnam(sys_get_temp_dir(), 'rek') . '.xlsx';
        file_put_contents($berkas, $r->streamedContent());
        $this->assertStringContainsString('BELUM RESMI', (string) IOFactory::load($berkas)->getActiveSheet()->getCell('A2')->getValue());
    }

    public function test_rekap_admin_tidak_berubah(): void
    {
        $r = $this->actingAs($this->admin)->get(route('admin.rekap-sks.index'))->assertOk();

        $this->assertSame(12, $r->viewData('rekap')['dosen'][0]['total']);   // admin tetap melihat semua status aktif, termasuk draf
        $r->assertDontSee('BELUM RESMI');
    }

    // ---------- Dashboard ----------

    public function test_dashboard_mengikuti_pilihan_tampilan(): void
    {
        $r = $this->get(route('pimpinan.dashboard'))->assertOk();
        $this->assertSame(1, $r->viewData('jadwal'));
        $this->assertSame(0, $r->viewData('beban')['lebih']);
        $this->assertSame(1, $r->viewData('beban')['kurang']);   // 3 SKS dari 12 wajib
        $r->assertDontSee('BELUM RESMI');

        $r2 = $this->get(route('pimpinan.dashboard', ['tampil' => 'semua']))->assertOk();
        $this->assertSame(3, $r2->viewData('jadwal'));
        $this->assertSame('Dipublikasikan + dalam peninjauan', $r2->viewData('labelTampil'));
        $r2->assertSee('BELUM RESMI');

        $r3 = $this->get(route('pimpinan.dashboard', ['tampil' => 'peninjauan']))->assertOk();
        $this->assertSame(2, $r3->viewData('jadwal'));
    }

    public function test_dashboard_beban_hanya_menghitung_dosen_yang_terlihat_pada_pilihan(): void
    {
        $lain = Dosen::create(['nama_lengkap' => 'Dosen Peninjauan, M.T.', 'nama_kunci' => 'dosen peninjauan', 'sks_wajib_khusus' => 12]);
        $this->sisip('MK Hanya Ditinjau', $lain, $this->kC, 5, '13:00:00', '15:00:00', 'under_review');

        $this->assertSame(1, $this->get(route('pimpinan.dashboard'))->viewData('beban')['kurang']);
        $this->assertSame(2, $this->get(route('pimpinan.dashboard', ['tampil' => 'semua']))->viewData('beban')['kurang']);
    }

    public function test_dashboard_nilai_tampil_ngawur_dianggap_bawaan(): void
    {
        $r = $this->get(route('pimpinan.dashboard', ['tampil' => 'draft']))->assertOk();
        $this->assertSame(1, $r->viewData('jadwal'));
        $r->assertDontSee('BELUM RESMI');
    }
}
