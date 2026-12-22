<?php

namespace Tests\Unit\Tahap7;

use App\Services\DokumenJadwalService;
use PHPUnit\Framework\TestCase;

/** Format dokumen mahasiswa (blok per kelas) dan dosen (rekap per dosen). Murni logika, tanpa database. */
class DokumenJadwalTest extends TestCase
{
    private function r(array $kelas, string $mk, int $sks, int $hari, string $mulai, string $selesai, string $ruang, string $dosen, ?string $agama = null): array
    {
        return [
            'kelas' => array_map(fn ($k) => ['kode' => $k[0], 'semester' => $k[1]], $kelas),
            'mk' => $mk, 'agama' => $agama, 'sks' => $sks, 'hari' => $hari, 'mulai' => $mulai, 'selesai' => $selesai, 'ruang' => $ruang, 'dosen' => $dosen,
        ];
    }

    private function contoh(): array
    {
        return [
            $this->r([['3B', 3]], 'Web Uji', 3, 1, '10:00', '12:30', 'LAB1', 'Budi Uji, S.Kom.'),
            $this->r([['3A', 3]], 'Web Uji', 3, 1, '07:30', '10:00', 'LAB5', 'Budi Uji, S.Kom.'),
            $this->r([['3A', 3]], 'Aljabar Uji', 2, 2, '10:50', '12:30', 'B7', 'Ani Uji, S.Pd.'),
            $this->r([['3A', 3], ['3B', 3]], 'Gabungan Uji', 2, 3, '13:00', '14:40', 'R1', 'Ani Uji, S.Pd.'),
            $this->r([['5 JAR 1', 5]], 'Jaringan Uji', 3, 4, '07:30', '10:00', 'LAB3', ''),
            $this->r([['ISLAM 1A (Gab. A - B)', 1]], 'Agama Islam', 3, 4, '10:00', '12:30', 'G8', 'Citra Uji, S.Ag.', 'islam'),
        ];
    }

    public function test_blok_mahasiswa_per_semester_per_kelas_urut_nama_mk_dengan_total_sks(): void
    {
        $s = (new DokumenJadwalService())->susunMahasiswa($this->contoh());

        $this->assertSame([3, 5], array_keys($s['semester']));
        $this->assertSame(['3A', '3B'], array_column($s['semester'][3], 'kelas'));

        $a = $s['semester'][3][0];
        $this->assertSame(['Aljabar Uji', 'Gabungan Uji', 'Web Uji'], array_column($a['baris'], 'mk'));   // urut abjad
        $this->assertSame(7, $a['total']);                                                              // 2 + 2 + 3
        $this->assertSame(['mk' => 'Aljabar Uji', 'sks' => 2, 'jam' => '10.50 - 12.30', 'hari' => 'Selasa', 'ruang' => 'B7', 'dosen' => 'Ani Uji, S.Pd.'], $a['baris'][0]);
        $this->assertSame(5, $s['semester'][3][1]['total']);                                            // 3B: Gabungan 2 + Web 3
    }

    public function test_jadwal_gabungan_muncul_di_setiap_kelasnya(): void
    {
        $s = (new DokumenJadwalService())->susunMahasiswa($this->contoh());

        $this->assertContains('Gabungan Uji', array_column($s['semester'][3][0]['baris'], 'mk'));
        $this->assertContains('Gabungan Uji', array_column($s['semester'][3][1]['baris'], 'mk'));
    }

    public function test_mata_kuliah_agama_dipisah_ke_bagian_tersendiri(): void
    {
        $s = (new DokumenJadwalService())->susunMahasiswa($this->contoh());

        $this->assertCount(1, $s['agama']);
        $this->assertSame('ISLAM 1A (Gab. A - B)', $s['agama'][0]['kelas']);
        $this->assertSame('10.00 - 12.30', $s['agama'][0]['jam']);
        $this->assertArrayNotHasKey(1, $s['semester']);   // tidak membentuk blok semester 1
    }

    public function test_mk_agama_pada_kelas_biasa_tetap_dalam_blok_kelas(): void
    {
        $s = (new DokumenJadwalService())->susunMahasiswa([$this->r([['6 GAB 1 JAR', 6]], 'Agama', 3, 3, '07:30', '10:00', 'C1', 'Dosen Uji', 'islam')]);

        $this->assertSame([], $s['agama']);
        $this->assertSame('6 GAB 1 JAR', $s['semester'][6][0]['kelas']);
    }

    public function test_urutan_kelas_natural(): void
    {
        $baris = [];
        foreach (['2B', '2A', '2M', '2C'] as $k) {
            $baris[] = $this->r([[$k, 2]], 'MK', 2, 1, '07:30', '09:10', 'R1', 'D');
        }
        $s = (new DokumenJadwalService())->susunMahasiswa($baris);

        $this->assertSame(['2A', '2B', '2C', '2M'], array_column($s['semester'][2], 'kelas'));
    }

    public function test_baris_excel_mahasiswa(): void
    {
        $layanan = new DokumenJadwalService();
        $h = $layanan->barisExcelMahasiswa($layanan->susunMahasiswa($this->contoh()));

        $this->assertSame('SEMESTER 3', $h[0][0]);
        $this->assertSame(['3A', 'Aljabar Uji', 2, '10.50 - 12.30', 'Selasa', 'B7', 'Ani Uji, S.Pd.'], $h[1]);
        $this->assertSame('', $h[2][0]);                                  // label kelas hanya di baris pertama blok
        $this->assertSame(['', 'Total SKS', 7, '', '', '', ''], $h[4]);
        $this->assertContains(['MATA KULIAH PENDIDIKAN AGAMA', '', '', '', '', '', ''], $h);
    }

    // ---------------- dosen ----------------

    public function test_rekap_dosen_urut_abjad_lalu_hari_dan_jam_dosen_kosong_di_akhir(): void
    {
        $s = (new DokumenJadwalService())->susunDosen($this->contoh());

        $this->assertSame(['Ani Uji, S.Pd.', 'Ani Uji, S.Pd.', 'Budi Uji, S.Kom.', 'Budi Uji, S.Kom.', 'Citra Uji, S.Ag.', '(Tanpa dosen)'], array_column($s, 'dosen'));
        $this->assertSame(['Selasa', 'Rabu'], [$s[0]['hari'], $s[1]['hari']]);
        $this->assertSame(['07.30 - 10.00', '10.00 - 12.30'], [$s[2]['jam'], $s[3]['jam']]);   // Budi: 3A pukul 07.30 lalu 3B pukul 10.00
    }

    public function test_jadwal_gabungan_pada_rekap_dosen_satu_baris_dengan_kelas_digabung(): void
    {
        $s = (new DokumenJadwalService())->susunDosen($this->contoh());

        $this->assertSame('3A, 3B', $s[1]['kelas']);
    }

    public function test_dua_susunan_kolom_dosen(): void
    {
        $layanan = new DokumenJadwalService();
        $s = $layanan->susunDosen([$this->r([['2N', 2]], 'Elektronika Uji', 2, 1, '13:00', '14:40', 'H6', 'Abdul Uji, S.Pd.')]);

        $this->assertSame(['HARI', 'JAM', 'KELAS', 'MATA KULIAH', 'DOSEN', 'RUANGAN', 'SKS'], DokumenJadwalService::SUSUNAN_DOSEN['hari']);
        $this->assertSame(['Senin', '13.00 - 14.40', '2N', 'Elektronika Uji', 'Abdul Uji, S.Pd.', 'H6', 2], $layanan->barisDosen($s, 'hari')[0]);
        $this->assertSame(['KELAS', 'Nama Mata Kuliah', 'SKS', 'JAM', 'HARI', 'RUANGAN', 'NAMA DOSEN'], DokumenJadwalService::SUSUNAN_DOSEN['kelas']);
        $this->assertSame(['2N', 'Elektronika Uji', 2, '13.00 - 14.40', 'Senin', 'H6', 'Abdul Uji, S.Pd.'], $layanan->barisDosen($s, 'kelas')[0]);
    }

    public function test_susunan_bawaan_mengikuti_periode(): void
    {
        $this->assertSame('hari', DokumenJadwalService::susunanBawaan('genap'));
        $this->assertSame('kelas', DokumenJadwalService::susunanBawaan('ganjil'));
    }

    public function test_tanggal_indonesia(): void
    {
        $this->assertSame('5 September 2026', DokumenJadwalService::tanggalIndonesia(new \DateTime('2026-09-05')));
        $this->assertSame('28 Februari 2025', DokumenJadwalService::tanggalIndonesia(new \DateTime('2025-02-28')));
    }

    public function test_data_kosong(): void
    {
        $layanan = new DokumenJadwalService();

        $this->assertSame(['semester' => [], 'agama' => []], $layanan->susunMahasiswa([]));
        $this->assertSame([], $layanan->susunDosen([]));
        $this->assertSame([], $layanan->barisExcelMahasiswa(['semester' => [], 'agama' => []]));
    }
}
