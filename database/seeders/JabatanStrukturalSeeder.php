<?php

namespace Database\Seeders;

use App\Models\JabatanStruktural;
use Illuminate\Database\Seeder;

/**
 * Nilai awal diambil dari berkas REKAP SKS DOSEN INFORMATIKA (Genap 2025/2026).
 * Aman dijalankan ulang: yang sudah ada tidak diubah, sehingga perubahan admin tidak tertimpa.
 *
 * Ejaan disamakan: KA.PRODI dan KETUA PRODI menjadi "Ketua Prodi" (keduanya 8 SKS), dan
 * "KEPALA BIIRO ADMINISTRASI" menjadi "Kepala Biro Administrasi".
 * "KETUA KOMDIS" sengaja tidak diisi: pada berkas bernilai 0 SKS, tetapi pemegangnya
 * juga berstatus "-", sehingga belum jelas apakah 0 berasal dari jabatan atau statusnya.
 */
class JabatanStrukturalSeeder extends Seeder
{
    public const DATA = [
        ['Dekan', 3],
        ['Wakil Dekan', 6],
        ['Dir. Akademik', 6],
        ['Dir. Sistem Informasi', 6],
        ['Ketua Prodi', 8],
        ['Ka. Lab', 9],
        ['Ka. UP PMB', 9],
        ['Kepala Biro Administrasi', 9],
        ['Ka. UP KKN', 12],
        ['Ka. Prodi Pasca', 12],
        ['GPM', 12],
        ['SPMPS', 12],
        ['Humas', 12],
        ['Pengelola HKI', 12],
    ];

    public function run(): void
    {
        foreach (self::DATA as [$nama, $sks]) {
            JabatanStruktural::firstOrCreate(['nama' => $nama], ['sks_wajib' => $sks]);
        }
    }
}
