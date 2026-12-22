<?php

namespace Tests\Unit\Tahap7;

use App\Services\Impor\ImporJadwalService;
use App\Services\Impor\PdfJadwalParser;
use App\Services\Impor\PdfTeks;
use App\Services\Impor\PembacaBerkas;
use PHPUnit\Framework\TestCase;

/** Logika murni impor: pembaca teks PDF, pembacaan tabel Excel, dan kunci kelas. Tanpa database. */
class ImporUnitTest extends TestCase
{
    private function pdf(array $baris): array
    {
        return (new PdfJadwalParser())->parse($baris);
    }

    private function tabel(array $tabel): array
    {
        return (new PembacaBerkas(new PdfTeks(), new PdfJadwalParser()))->dariTabel($tabel);
    }

    // ---------- PDF: format per blok ----------

    public function test_blok_dengan_label_di_tengah_diberikan_ke_semua_baris_blok(): void
    {
        $h = $this->pdf([
            '    KELAS        Nama Mata Kuliah     SKS    JAM     HARI   RUANGAN   NAMA DOSEN',
            '              Pemrograman Uji          3    07.30   -     10.00   Senin    LAB1    Dosen Satu, S.Kom., M.Kom.',
            '    3A        Basis Data Uji           2    10.50   -     12.30   Selasa   R1      Dosen Dua, S.Pd., M.Pd.',
            '              Jaringan Uji             3    13.00   -     15.30   Rabu     LAB2    Dosen Tiga, S.T., M.T.',
            '                                      8',
            '    KELAS',
            '              Pemrograman Uji          3    10.00   -     12.30   Kamis    LAB1    Dosen Satu, S.Kom., M.Kom.',
            '    3B                                  ',
        ]);

        $this->assertCount(4, $h['baris']);
        $this->assertSame(['3A', '3A', '3A', '3B'], array_column($h['baris'], 'kelas'));
        $this->assertSame([], $h['gagal']);
        $this->assertSame(['Pemrograman Uji', 3, 1, '07:30', '10:00', 'LAB1', 'Dosen Satu, S.Kom., M.Kom.'],
            [$h['baris'][0]['mata_kuliah'], $h['baris'][0]['sks'], $h['baris'][0]['hari'], $h['baris'][0]['jam_mulai'], $h['baris'][0]['jam_selesai'], $h['baris'][0]['ruangan'], $h['baris'][0]['dosen']]);
    }

    public function test_label_pada_barisnya_sendiri_dan_label_gabungan(): void
    {
        $h = $this->pdf([
            '  KELAS         NAMA MATA KULIAH      SKS    HARI     JAM          RUANGAN    NAMA DOSEN',
            '          Struktur Uji       2        Kamis    07.30 - 09.10     LAB 3     Dosen Satu, S.Kom.',
            '4 GAB 1 JAR',
            '          Sistem Uji         3        Jumat    13.00 - 15.30     B11       Dosen Dua, S.Pd.',
        ]);

        $this->assertSame(['4 GAB 1 JAR', '4 GAB 1 JAR'], array_column($h['baris'], 'kelas'));
        $this->assertSame('LAB3', $h['baris'][0]['ruangan']);   // "LAB 3" dirapatkan
        $this->assertSame(5, $h['baris'][1]['hari']);
    }

    public function test_format_dengan_kelas_pada_setiap_baris(): void
    {
        $h = $this->pdf([
            'KELAS         Hari      Waktu                  Mata Kuliah                SKS      Ruangan   Nama Dosen',
            'Infor. 1A    Kamis    13.00-14.40             Etika Uji                    2      R6      Dosen Satu, S.Pd., M.Pd.',
            'Infor. 1B    Senin    07.30-10.00        Algoritma & Struktur Uji          3      H1      Dosen Dua, S.T.',
        ]);

        $this->assertSame(['Infor. 1A', 'Infor. 1B'], array_column($h['baris'], 'kelas'));
        $this->assertSame('Algoritma & Struktur Uji', $h['baris'][1]['mata_kuliah']);
        $this->assertSame('13:00', $h['baris'][0]['jam_mulai']);
    }

    // ---------- PDF: kejujuran data ----------

    public function test_jam_rusak_dilaporkan_dan_tidak_ditebak(): void
    {
        $h = $this->pdf([
            '    KELAS',
            '              Keamanan Uji             2    46304   -     10.50   Kamis     E11    Dosen Satu, S.Kom.',
            '    5 JAR 1   Jaringan Uji             3    10.00   -     12.30   Selasa    B11    Dosen Dua, S.Pd.',
        ]);

        $this->assertCount(1, $h['baris']);
        $this->assertSame('5 JAR 1', $h['baris'][0]['kelas']);
        $this->assertCount(1, $h['gagal']);
        $this->assertStringContainsString('tidak dikenali', $h['gagal'][0]['alasan']);
    }

    public function test_baris_tanpa_label_blok_dilaporkan_kelas_tidak_dapat_ditentukan(): void
    {
        $h = $this->pdf([
            '    KELAS',
            '              Pemrograman Uji          3    07.30   -     10.00   Senin    LAB1    Dosen Satu, S.Kom.',
        ]);

        $this->assertSame([], $h['baris']);
        $this->assertSame('Kelas tidak dapat ditentukan dari PDF.', $h['gagal'][0]['alasan']);
    }

    public function test_dua_label_dalam_satu_blok_membuat_batas_blok_tidak_jelas(): void
    {
        $h = $this->pdf([
            'Kls     Hari      Waktu                  Mata Kuliah              SKS   R       Nama Dosen',
            '      Senin    07.30 - 10.00           Kuliah Satu           3    G7      Dosen Satu, S.Kom.',
            '2A',
            '      Selasa   07.30 - 10.00           Kuliah Dua            3    R3      Dosen Dua, S.Kom.',
            '2B',
            '      Rabu     07.30 - 10.00           Kuliah Tiga           3    R5      Dosen Tiga, S.Kom.',
        ]);

        $this->assertSame([], $h['baris']);
        $this->assertCount(3, $h['gagal']);
        $this->assertStringContainsString('Batas blok', $h['gagal'][0]['alasan']);
    }

    public function test_jam_selesai_tidak_lebih_besar_ditolak(): void
    {
        $h = $this->pdf(['Infor. 1A    Kamis    14.40-13.00      Etika Uji      2      R6      Dosen Satu, S.Pd.']);

        $this->assertSame([], $h['baris']);
        $this->assertStringContainsString('Jam selesai', $h['gagal'][0]['alasan']);
    }

    public function test_baris_judul_dan_tanda_tangan_tidak_dianggap_gagal(): void
    {
        $h = $this->pdf([
            '   UNIVERSITAS UJI',
            '   JADWAL PERKULIAHAN SEMESTER GANJIL',
            'KELAS         Hari      Waktu                  Mata Kuliah                SKS     Nama Dosen',
            '                               Palopo, 5 September 2026',
            'Ketua Program Studi, hari Senin',
        ]);

        $this->assertSame([], $h['baris']);
        $this->assertSame([], $h['gagal']);
    }

    // ---------- Tabel Excel/CSV ----------

    public function test_tabel_dibaca_dengan_alias_judul_dan_format_jam_beragam(): void
    {
        $h = $this->tabel([
            ['Kelas', 'Mata Kuliah', 'SKS', 'Hari', 'Jam Mulai', 'Jam Selesai', 'Ruangan', 'Dosen'],
            ['3A', 'Basis Data Uji', '3', 'Senin', 0.3125, '10.00', 'lab 1', 'Dosen Satu'],
            ['3B', 'Basis Data Uji', 3, 2, '13:00', 15.3 + 0.0, 'R1', null],   // 15.3 = "15.30" terbaca angka
            [null, null, null, null, null, null, null, null],                // baris kosong dilewati
        ]);

        $this->assertCount(2, $h['baris']);
        $this->assertSame([], $h['ditolak']);
        $this->assertSame(['07:30', '10:00', 1], [$h['baris'][0]['jam_mulai'], $h['baris'][0]['jam_selesai'], $h['baris'][0]['hari']]);
        $this->assertSame(['13:00', '15:30', 2], [$h['baris'][1]['jam_mulai'], $h['baris'][1]['jam_selesai'], $h['baris'][1]['hari']]);
        $this->assertSame(2, $h['baris'][0]['no']);
    }

    public function test_judul_kolom_alternatif_dan_kolom_jam_tunggal(): void
    {
        $h = $this->tabel([
            ['KELAS', 'Nama Mata Kuliah', 'SKS', 'Hari', 'Jam', 'Ruang', 'Nama Dosen'],
            ['3A', 'Kuliah Uji', 2, 'Rabu', '07.30 - 09.10', 'R1', 'Dosen Satu'],
        ]);

        $this->assertCount(1, $h['baris']);
        $this->assertSame(['07:30', '09:10', 'R1'], [$h['baris'][0]['jam_mulai'], $h['baris'][0]['jam_selesai'], $h['baris'][0]['ruangan']]);
    }

    public function test_kolom_wajib_hilang_menjadi_galat(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('mata_kuliah');

        $this->tabel([['Kelas', 'SKS'], ['3A', 3]]);
    }

    public function test_baris_tidak_valid_ditolak_dengan_alasan(): void
    {
        $h = $this->tabel([
            ['Kelas', 'Mata Kuliah', 'SKS', 'Hari', 'Jam Mulai', 'Jam Selesai', 'Ruangan', 'Dosen'],
            ['3A', 'Kuliah A', 'tiga', 'Senin', '07.30', '10.00', 'R1', 'D'],      // SKS bukan angka
            ['3A', 'Kuliah B', 3, 'Hariku', '07.30', '10.00', 'R1', 'D'],          // hari salah
            ['3A', 'Kuliah C', 3, 'Senin', '10.00', '07.30', 'R1', 'D'],           // jam terbalik
            ['3A', 'Kuliah D', 3, 'Senin', '07.30', '10.00', '', 'D'],             // ruangan kosong
            ['3A', 'Kuliah E', 3, 'Senin', '', '', 'R1', 'D'],                     // hari tanpa jam
            ['', 'Kuliah F', 3, null, null, null, null, 'D'],                      // kelas kosong
            ['3A', 'Kuliah G', 3, null, null, null, null, 'D'],                    // penugasan saja: sah
        ]);

        $this->assertCount(1, $h['baris']);
        $this->assertSame('Kuliah G', $h['baris'][0]['mata_kuliah']);
        $this->assertNull($h['baris'][0]['hari']);
        $this->assertCount(6, $h['ditolak']);
        $this->assertSame([2, 3, 4, 5, 6, 7], array_column($h['ditolak'], 'no'));
    }

    // ---------- Kunci kelas ----------

    public function test_kunci_kelas_menyamakan_penulisan_label(): void
    {
        $this->assertSame('1a', ImporJadwalService::kunciKelas('Infor. 1A'));
        $this->assertSame('1a', ImporJadwalService::kunciKelas('1A'));
        $this->assertSame('5jar1', ImporJadwalService::kunciKelas('5 JAR 1'));
        $this->assertSame('7gab2mul', ImporJadwalService::kunciKelas('7 GAB 2 MUL'));
        $this->assertSame('islam1a', ImporJadwalService::kunciKelas('ISLAM 1A (Gab. A - B)'));
        $this->assertSame('islam1e', ImporJadwalService::kunciKelas('ISLAM 1E (Gab. F - G'));
    }
}
