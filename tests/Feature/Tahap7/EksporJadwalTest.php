<?php

namespace Tests\Feature\Tahap7;

use App\Services\EksporJadwalService;
use PHPUnit\Framework\Attributes\DataProvider;

class EksporJadwalTest extends TahapTujuhTestCase
{
    private function isi(): void
    {
        $this->sisip('Pemrograman Uji', $this->dosen, $this->kA, 1, '07:30:00', '10:00:00', 'published');
        $this->sisip('Basis Data Uji', $this->dosen, [$this->kA, $this->kB], 2, '07:30:00', '10:00:00', 'draft');
        $this->sisip('Jaringan Uji', null, $this->kB, 3, '13:00:00', '15:30:00', 'archived');
    }

    public function test_baris_ekspor_memakai_urutan_kolom_format_impor(): void
    {
        $this->isi();
        $layanan = app(EksporJadwalService::class);

        $baris = $layanan->baris($layanan->jadwal($this->ta));

        $this->assertSame(['Kelas', 'Mata Kuliah', 'SKS', 'Hari', 'Jam Mulai', 'Jam Selesai', 'Ruangan', 'Dosen'], array_slice(EksporJadwalService::JUDUL, 0, 8));
        $this->assertCount(2, $baris);                                   // yang archived tidak ikut
        $this->assertSame(['3A', 'Pemrograman Uji', 3, 'Senin', '07:30', '10:00', 'R1', 'Dosen Satu, S.Kom., M.Kom.'], array_slice($baris[0], 0, 8));
        $this->assertSame('3A, 3B', $baris[1][0]);                       // kelas gabungan dalam satu baris
    }

    public function test_filter_ekspor(): void
    {
        $this->isi();
        $layanan = app(EksporJadwalService::class);

        $this->assertCount(1, $layanan->jadwal($this->ta, ['status' => 'published']));
        $this->assertCount(1, $layanan->jadwal($this->ta, ['status' => 'archived']));
        $this->assertCount(2, $layanan->jadwal($this->ta, ['kelas_id' => $this->kA->id]));
        $this->assertCount(1, $layanan->jadwal($this->ta, ['kelas_id' => $this->kB->id]));    // yang archived dikecualikan
        $this->assertCount(2, $layanan->jadwal($this->ta, ['dosen_id' => $this->dosen->id]));
        $this->assertCount(2, $layanan->jadwal($this->ta, ['semester' => 3]));
        $this->assertCount(0, $layanan->jadwal($this->ta, ['semester' => 5]));
    }

    public function test_jadwal_simulasi_dan_periode_lain_tidak_ikut(): void
    {
        $this->isi();
        $sim = \App\Models\SimulasiJadwal::create(['tahun_akademik_id' => $this->ta->id, 'nama' => 'Sim', 'cakupan' => 'semua', 'status' => 'draft']);
        $j = $this->sisip('Dari Simulasi', $this->dosen, $this->kC, 4);
        $j->update(['simulasi_id' => $sim->id]);

        $layanan = app(EksporJadwalService::class);

        $this->assertCount(2, $layanan->jadwal($this->ta));
    }

    public function test_dokumen_mahasiswa_dan_dosen_dari_jadwal_sistem(): void
    {
        $this->isi();
        $layanan = app(\App\Services\DokumenJadwalService::class);
        $baris = $layanan->dariJadwal(app(EksporJadwalService::class)->jadwal($this->ta));

        $mhs = $layanan->susunMahasiswa($baris);
        $this->assertSame([3], array_keys($mhs['semester']));
        $this->assertSame(['3A', '3B'], array_column($mhs['semester'][3], 'kelas'));
        $this->assertCount(2, $mhs['semester'][3][0]['baris']);          // 3A: Pemrograman + Basis Data (gabungan)
        $this->assertCount(1, $mhs['semester'][3][1]['baris']);          // 3B: Basis Data (gabungan)

        $dsn = $layanan->susunDosen($baris);
        $this->assertSame(['Dosen Satu, S.Kom., M.Kom.', 'Dosen Satu, S.Kom., M.Kom.'], array_column($dsn, 'dosen'));
        $this->assertSame('3A, 3B', $dsn[1]['kelas']);
    }

    public function test_nama_berkas_aman(): void
    {
        $nama = EksporJadwalService::namaBerkas($this->ta, 'jadwal', 'xlsx');

        $this->assertMatchesRegularExpression('/^jadwal-[A-Za-z0-9-]+\.xlsx$/', $nama);
    }

    public static function kombinasiUnduhan(): array
    {
        return [
            'mahasiswa pdf' => ['mahasiswa', 'pdf'], 'mahasiswa xlsx' => ['mahasiswa', 'xlsx'],
            'dosen pdf' => ['dosen', 'pdf'], 'dosen xlsx' => ['dosen', 'xlsx'],
            'data xlsx' => ['data', 'xlsx'], 'data csv' => ['data', 'csv'],
        ];
    }

    #[DataProvider('kombinasiUnduhan')]
    public function test_unduh_setiap_jenis_dan_format(string $jenis, string $format): void
    {
        $this->isi();

        $r = $this->actingAs($this->admin)->get(route('admin.impor-ekspor.ekspor', ['jenis' => $jenis, 'format' => $format]));

        $r->assertOk()->assertDownload();
        $this->assertStringContainsString('.' . $format, $r->headers->get('Content-Disposition'));
    }

    public function test_pdf_dosen_dan_mahasiswa_bertipe_pdf_dan_memuat_pejabat(): void
    {
        $this->isi();

        $r = $this->actingAs($this->admin)->get(route('admin.impor-ekspor.ekspor', [
            'jenis' => 'dosen', 'format' => 'pdf', 'susunan' => 'kelas', 'tanggal' => '2026-09-05',
            'dekan_nama' => 'Dekan Uji', 'dekan_nidn' => '1111', 'kaprodi_nama' => 'Kaprodi Uji', 'kaprodi_nidn' => '2222',
        ]));

        $r->assertOk();
        $this->assertStringContainsString('application/pdf', $r->headers->get('Content-Type'));
        $this->assertSame('Dekan Uji', \App\Models\KonfigurasiPenjadwalan::nilai('pejabat_dekan_nama'));
        $this->assertSame('2222', \App\Models\KonfigurasiPenjadwalan::nilai('pejabat_kaprodi_nidn'));
    }

    public function test_pejabat_tersimpan_tampil_kembali_pada_formulir(): void
    {
        \App\Models\KonfigurasiPenjadwalan::updateOrCreate(['kunci' => 'pejabat_dekan_nama'], ['nilai' => 'Dekan Tersimpan']);

        $this->actingAs($this->admin)->get(route('admin.impor-ekspor.index'))->assertOk()->assertSee('Dekan Tersimpan');
    }

    public function test_ekspor_memvalidasi_masukan_dan_membatasi_akses(): void
    {
        $u = fn (array $p) => route('admin.impor-ekspor.ekspor', $p);

        $this->actingAs($this->admin)->get($u(['jenis' => 'mahasiswa', 'format' => 'docx']))->assertSessionHasErrors('format');
        $this->actingAs($this->admin)->get($u(['jenis' => 'lain', 'format' => 'xlsx']))->assertSessionHasErrors('jenis');
        $this->actingAs($this->admin)->get($u(['jenis' => 'data', 'format' => 'xlsx', 'semester' => 12]))->assertSessionHasErrors('semester');
        $this->actingAs($this->admin)->get($u(['jenis' => 'dosen', 'format' => 'xlsx', 'susunan' => 'acak']))->assertSessionHasErrors('susunan');
        $this->actingAs($this->akun('dosen', 'dosen-x'))->get($u(['jenis' => 'data', 'format' => 'xlsx']))->assertForbidden();
        auth()->logout();
        $this->get($u(['jenis' => 'data', 'format' => 'xlsx']))->assertRedirect('/login');
    }

    public function test_kombinasi_tidak_didukung_ditolak(): void
    {
        $this->isi();

        $this->actingAs($this->admin)->from('/admin/impor-ekspor')
            ->get(route('admin.impor-ekspor.ekspor', ['jenis' => 'mahasiswa', 'format' => 'csv']))->assertRedirect('/admin/impor-ekspor');
        $this->actingAs($this->admin)->from('/admin/impor-ekspor')
            ->get(route('admin.impor-ekspor.ekspor', ['jenis' => 'data', 'format' => 'pdf']))->assertRedirect('/admin/impor-ekspor');
    }

    public function test_hasil_ekspor_dapat_diimpor_kembali(): void
    {
        $this->sisip('Pemrograman Uji', $this->dosen, $this->kA, 1);
        $layanan = app(EksporJadwalService::class);
        $baris = $layanan->baris($layanan->jadwal($this->ta));
        \App\Models\Jadwal::query()->delete();      // kosongkan, lalu impor ulang dari hasil ekspor

        $tabel = array_merge([EksporJadwalService::JUDUL], $baris);
        $baca = app(\App\Services\Impor\PembacaBerkas::class)->dariTabel($tabel);
        $this->assertCount(1, $baca['baris']);
        $this->assertSame([], $baca['ditolak']);

        $h = app(\App\Services\Impor\ImporJadwalService::class)->jalankan($baca['baris'], $this->ta, true);
        $this->assertSame(1, $h['ringkasan']['jadwal']);
        $this->assertSame(1, \App\Models\Jadwal::count());
    }
}
