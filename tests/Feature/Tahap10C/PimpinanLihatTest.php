<?php

namespace Tests\Feature\Tahap10C;

use App\Models\ActivityLog;
use App\Models\BebanTambahan;
use App\Models\Dosen;
use App\Models\TahunAkademik;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Feature\Tahap7\TahapTujuhTestCase;

/** Tahap 10C-2: pimpinan melihat Rekap SKS Dosen dan Jadwal Dosen (hanya baca, dapat diunduh). */
class PimpinanLihatTest extends TahapTujuhTestCase
{
    private User $pimpinan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pimpinan = $this->akun('pimpinan', 'wr-uji');
        $this->pimpinan->update(['jabatan' => 'Wakil Rektor Bidang Akademik']);
        $this->actingAs($this->pimpinan);
    }

    private function dosenBaru(string $nama): Dosen
    {
        return Dosen::create(['nama_lengkap' => $nama, 'nama_kunci' => Dosen::buatNamaKunci($nama)]);
    }

    private function bukaExcel($respons)
    {
        return IOFactory::load($respons->baseResponse->getFile()->getPathname())->getActiveSheet();
    }

    // ---------- Rekap SKS Dosen ----------

    public function test_pimpinan_melihat_rekap_sks_dengan_tombol_unduh(): void
    {
        $d = $this->dosenBaru('Rekap Pimpinan, S.Kom.');
        $this->sisip('MK Rekap', $d, $this->kA, 1, '07:30:00', '10:00:00', 'published', null, 6);

        $this->get(route('pimpinan.rekap-sks.index'))->assertOk()
            ->assertSee('Rekap SKS Dosen')->assertSee('Rekap Pimpinan, S.Kom.')->assertSee('Unduh Excel')
            ->assertSee(route('pimpinan.rekap-sks.ekspor', ['tahun_akademik_id' => $this->ta->id]), false);
    }

    public function test_nama_dosen_pada_rekap_pimpinan_mengarah_ke_jadwal_dosen_bukan_halaman_admin(): void
    {
        $d = $this->dosenBaru('Tautan Dosen, S.Kom.');
        $this->sisip('MK Tautan', $d, $this->kA, 1, '07:30:00', '09:00:00', 'published');

        $r = $this->get(route('pimpinan.rekap-sks.index'))->assertOk();
        $r->assertSee('dosen_id=' . $d->id, false);
        $r->assertDontSee(route('admin.dosen.show', $d), false);
    }

    public function test_rekap_admin_tetap_menautkan_ke_detail_dosen(): void
    {
        $d = $this->dosenBaru('Tautan Admin, S.Kom.');
        $this->sisip('MK Admin', $d, $this->kA, 1, '07:30:00', '09:00:00', 'published');

        $this->actingAs($this->admin)->get(route('admin.rekap-sks.index'))->assertOk()->assertSee(route('admin.dosen.show', $d), false);
    }

    public function test_pimpinan_mengunduh_rekap_excel_dan_tercatat(): void
    {
        $d = $this->dosenBaru('Unduh Rekap, S.Kom.');
        $this->sisip('MK Unduh', $d, $this->kA, 1, '07:30:00', '09:00:00', 'published', null, 2);

        $r = $this->get(route('pimpinan.rekap-sks.ekspor'))->assertOk();
        $this->assertStringContainsString('rekap-sks-dosen-2026-2027-ganjil.xlsx', $r->headers->get('content-disposition'));
        $s = IOFactory::load($this->simpanSementara($r->streamedContent()))->getActiveSheet();
        $this->assertSame('Unduh Rekap, S.Kom.', $s->getCell('B5')->getValue());
        $this->assertTrue(ActivityLog::where('aksi', 'ekspor')->where('user_id', $this->pimpinan->id)->where('deskripsi', 'like', 'Mengekspor Rekap SKS Dosen%')->exists());
    }

    private function simpanSementara(string $isi): string
    {
        $berkas = tempnam(sys_get_temp_dir(), 'pim') . '.xlsx';
        file_put_contents($berkas, $isi);

        return $berkas;
    }

    public function test_pimpinan_tidak_dapat_mengubah_beban_tambahan_atau_sks_wajib(): void
    {
        $d = $this->dosenBaru('Tidak Diubah, S.Kom.');

        $this->post(route('admin.beban-tambahan.store', $d), ['tahun_akademik_id' => $this->ta->id, 'mata_kuliah' => 'X', 'sks' => 2, 'prodi' => 'INFORMATIKA'])->assertForbidden();
        $this->put(route('admin.pengaturan.update', 'sks'), ['sks_wajib_standar' => 5])->assertForbidden();
        $this->assertSame(0, BebanTambahan::count());
    }

    // ---------- Jadwal Dosen ----------

    public function test_jadwal_dosen_menampilkan_semua_dosen_dan_hanya_yang_dipublikasikan(): void
    {
        $a = $this->dosenBaru('Alfa Terbit, S.Kom.');
        $b = $this->dosenBaru('Beta Terbit, S.Kom.');
        $c = $this->dosenBaru('Gamma Draf, S.Kom.');
        $this->sisip('MK Alfa', $a, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Beta', $b, $this->kB, 2, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Gamma', $c, $this->kC, 3, '07:30:00', '09:00:00', 'draft');

        $this->get(route('pimpinan.jadwal-dosen.index'))->assertOk()
            ->assertSeeInOrder(['Alfa Terbit, S.Kom.', 'MK Alfa', 'Beta Terbit, S.Kom.', 'MK Beta'])
            ->assertDontSee('MK Gamma')                                  // nama dosen tetap ada di pilihan dropdown, jadwal drafnya tidak
            ->assertSee('Unduh Excel')->assertSee('Unduh PDF')
            ->assertViewHas('jumlah', 2)->assertViewHas('jumlahDosen', 2);
    }

    public function test_filter_dosen_menampilkan_agenda_dosen_itu_saja(): void
    {
        $a = $this->dosenBaru('Pilih Satu, S.Kom.');
        $b = $this->dosenBaru('Pilih Dua, S.Kom.');
        $this->sisip('MK Satu', $a, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Dua', $b, $this->kB, 2, '07:30:00', '09:00:00', 'published');

        $this->get(route('pimpinan.jadwal-dosen.index', ['dosen_id' => $a->id]))->assertOk()
            ->assertSee('MK Satu')->assertDontSee('MK Dua')->assertViewHas('jumlah', 1);
    }

    public function test_filter_hari(): void
    {
        $a = $this->dosenBaru('Hari Satu, S.Kom.');
        $this->sisip('MK Senin', $a, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Rabu', $a, $this->kB, 3, '07:30:00', '09:00:00', 'published');

        $this->get(route('pimpinan.jadwal-dosen.index', ['hari' => 3]))->assertOk()->assertSee('MK Rabu')->assertDontSee('MK Senin');
    }

    public function test_tahun_akademik_dapat_dipilih_dan_masukan_aneh_ditolak(): void
    {
        $lain = TahunAkademik::create(['kode' => '2025/2026', 'periode' => 'genap', 'is_aktif' => false]);
        $a = $this->dosenBaru('Periode Aktif, S.Kom.');
        $this->sisip('MK Aktif', $a, $this->kA, 1, '07:30:00', '09:00:00', 'published');

        $this->get(route('pimpinan.jadwal-dosen.index', ['tahun_akademik_id' => $lain->id]))->assertOk()->assertSee('2025/2026 Genap')->assertDontSee('MK Aktif')->assertSee('Belum ada jadwal');
        $this->get(route('pimpinan.jadwal-dosen.index', ['tahun_akademik_id' => 99999]))->assertOk()->assertSee('MK Aktif');   // kembali ke periode aktif
        $this->get(route('pimpinan.jadwal-dosen.index', ['hari' => 9]))->assertSessionHasErrors('hari');
        $this->get(route('pimpinan.jadwal-dosen.index', ['dosen_id' => 99999]))->assertSessionHasErrors('dosen_id');
    }

    public function test_halaman_kosong_tanpa_tombol_unduh(): void
    {
        $this->get(route('pimpinan.jadwal-dosen.index'))->assertOk()->assertSee('Belum ada jadwal')->assertDontSee('Unduh Excel');
    }

    public function test_unduh_excel_jadwal_dosen(): void
    {
        $a = $this->dosenBaru('Excel Dosen, S.Kom.');
        $this->sisip('MK Excel', $a, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Draf Excel', $a, $this->kB, 2, '07:30:00', '09:00:00', 'draft');

        $r = $this->get(route('pimpinan.jadwal-dosen.unduh', ['format' => 'xlsx']))->assertOk();
        $this->assertStringContainsString('jadwal-dosen-2026-2027-ganjil.xlsx', $r->headers->get('content-disposition'));
        $s = $this->bukaExcel($r);
        $isi = json_encode($s->toArray());
        $this->assertStringContainsString('MK Excel', $isi);
        $this->assertStringContainsString('Excel Dosen, S.Kom.', $isi);
        $this->assertStringNotContainsString('MK Draf Excel', $isi);
        $this->assertTrue(ActivityLog::where('aksi', 'ekspor')->where('user_id', $this->pimpinan->id)->where('deskripsi', 'like', 'Mengekspor jadwal dosen%')->exists());
    }

    public function test_unduh_excel_mengikuti_filter_dosen(): void
    {
        $a = $this->dosenBaru('Filter Satu, S.Kom.');
        $b = $this->dosenBaru('Filter Dua, S.Kom.');
        $this->sisip('MK Satu F', $a, $this->kA, 1, '07:30:00', '09:00:00', 'published');
        $this->sisip('MK Dua F', $b, $this->kB, 2, '07:30:00', '09:00:00', 'published');

        $isi = json_encode($this->bukaExcel($this->get(route('pimpinan.jadwal-dosen.unduh', ['format' => 'xlsx', 'dosen_id' => $a->id])))->toArray());

        $this->assertStringContainsString('MK Satu F', $isi);
        $this->assertStringNotContainsString('MK Dua F', $isi);
    }

    public function test_unduh_pdf_jadwal_dosen(): void
    {
        $a = $this->dosenBaru('Pdf Dosen, S.Kom.');
        $this->sisip('MK Pdf', $a, $this->kA, 1, '07:30:00', '09:00:00', 'published');

        $r = $this->get(route('pimpinan.jadwal-dosen.unduh', ['format' => 'pdf']))->assertOk();

        $this->assertStringContainsString('application/pdf', $r->headers->get('content-type'));
        $this->assertStringContainsString('jadwal-dosen-2026-2027-ganjil.pdf', $r->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF', $r->getContent());
    }

    public function test_format_unduhan_tidak_dikenal_ditolak(): void
    {
        $this->get(route('pimpinan.jadwal-dosen.unduh', ['format' => 'exe']))->assertSessionHasErrors('format');
        $this->get(route('pimpinan.jadwal-dosen.unduh'))->assertSessionHasErrors('format');
    }

    // ---------- Akses ----------

    public function test_menu_pimpinan_aktif_dan_tidak_lagi_segera(): void
    {
        $this->get(route('pimpinan.dashboard'))->assertOk()
            ->assertSee(route('pimpinan.rekap-sks.index'), false)->assertSee(route('pimpinan.jadwal-dosen.index'), false);
    }

    public function test_peran_lain_dan_tamu_tidak_boleh_membuka_halaman_pimpinan(): void
    {
        $rute = [route('pimpinan.rekap-sks.index'), route('pimpinan.rekap-sks.ekspor'), route('pimpinan.jadwal-dosen.index'), route('pimpinan.jadwal-dosen.unduh', ['format' => 'xlsx'])];

        foreach ([$this->admin, $this->akun('dosen', 'd-x'), $this->akun('mahasiswa', 'm-x')] as $u) {
            $this->actingAs($u);
            foreach ($rute as $url) {
                $this->get($url)->assertForbidden();
            }
        }

        auth()->logout();
        foreach ($rute as $url) {
            $this->get($url)->assertRedirect('/login');
        }
    }

    public function test_pimpinan_nonaktif_tidak_dapat_membuka_halaman(): void
    {
        $this->pimpinan->update(['is_aktif' => false]);

        $this->get(route('pimpinan.jadwal-dosen.index'))->assertForbidden();
    }

    public function test_pimpinan_tidak_punya_rute_yang_mengubah_data(): void
    {
        foreach (app('router')->getRoutes() as $rute) {
            $nama = $rute->getName() ?? '';
            // Penulisan data oleh pimpinan hanya: mengirim saran, membalas dan mengubah status di kotak masuk penerima, serta menyetujui atau menolak pengajuan jadwal (10D-2)
            $menulis = ['pimpinan.saran.store', 'pimpinan.saran-masuk.balas', 'pimpinan.saran-masuk.status', 'pimpinan.pengajuan.setujui', 'pimpinan.pengajuan.tolak'];
            if (str_starts_with($nama, 'pimpinan.') && ! in_array($nama, $menulis, true)) {
                $this->assertSame(['GET', 'HEAD'], $rute->methods(), $nama . ' harus hanya baca');
            }
        }
    }
}
