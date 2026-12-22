<?php

namespace Tests\Unit\Tahap7;

use App\Services\Impor\PembacaMahasiswa;
use PHPUnit\Framework\TestCase;

class PembacaMahasiswaTest extends TestCase
{
    public function test_judul_kolom_dikenali_dengan_variasi_penulisan(): void
    {
        $h = (new PembacaMahasiswa())->dariTabel([
            ['NPM', 'Nama Mahasiswa', 'L/P', 'Kls', 'Agama', 'Tahun Masuk', 'Kelas Lain'],
            ['2024001', 'Budi Uji', 'L', '3A', 'Islam', 2024, '3B, 3C'],
        ]);

        $this->assertSame([], $h['ditolak']);
        $this->assertSame(['no' => 2, 'nim' => '2024001', 'nama' => 'Budi Uji', 'jenis_kelamin' => 'L', 'kelas' => '3A', 'agama' => 'Islam', 'angkatan' => 2024, 'kelas_tambahan' => '3B, 3C'], array_diff_key($h['baris'][0], ['teks' => 1]));
    }

    public function test_kolom_wajib_hilang_menjadi_galat(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('NIM');

        (new PembacaMahasiswa())->dariTabel([['Nama', 'Kelas'], ['Budi', '3A']]);
    }

    public function test_nim_dan_nama_kosong_ditolak_baris_kosong_dilewati(): void
    {
        $h = (new PembacaMahasiswa())->dariTabel([
            ['NIM', 'Nama'],
            ['', 'Tanpa Nim'],
            ['2024002', ''],
            ['', ''],
            ['2024003', 'Lengkap Uji'],
        ]);

        $this->assertCount(1, $h['baris']);
        $this->assertSame([2, 3], array_column($h['ditolak'], 'no'));
        $this->assertSame('NIM kosong.', $h['ditolak'][0]['alasan']);
        $this->assertSame('Nama kosong.', $h['ditolak'][1]['alasan']);
    }

    public function test_nim_angka_excel_tidak_menjadi_notasi_ilmiah(): void
    {
        $this->assertSame('2024001234567', PembacaMahasiswa::nim(2024001234567.0));
        $this->assertSame('2024001', PembacaMahasiswa::nim(2024001));
        $this->assertSame('0012345', PembacaMahasiswa::nim(" '0012345 "));
        $this->assertNull(PembacaMahasiswa::nim('  '));
        $this->assertNull(PembacaMahasiswa::nim(null));
    }

    public function test_spasi_ganda_pada_nama_dirapikan(): void
    {
        $h = (new PembacaMahasiswa())->dariTabel([['NIM', 'Nama'], ['2024004', "  Budi   Uji  "]]);

        $this->assertSame('Budi Uji', $h['baris'][0]['nama']);
    }
}
