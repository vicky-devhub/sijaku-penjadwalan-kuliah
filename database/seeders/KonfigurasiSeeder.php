<?php

namespace Database\Seeders;

use App\Models\KonfigurasiPenjadwalan;
use Illuminate\Database\Seeder;

class KonfigurasiSeeder extends Seeder
{
    public function run(): void
    {
        // Nilai turunan dari pola pada PDF jadwal (1 SKS = 50 menit; 3 SKS = 07.30-10.00; 2 SKS = 07.30-09.10).
        $data = [
            ['menit_per_sks',        '50',                        'Durasi 1 SKS dalam menit (3 SKS = 150 menit, 2 SKS = 100 menit)'],
            ['jam_mulai_operasional', '07:30',                    'Jam kuliah paling awal'],
            ['jam_selesai_operasional', '18:00',                  'Jam kuliah paling akhir'],
            ['istirahat_mulai',      '12:30',                     'Awal jeda istirahat (tidak ada kuliah)'],
            ['istirahat_selesai',    '13:00',                     'Akhir jeda istirahat'],
            ['hari_aktif',           '[1,2,3,4,5,6]',             'Senin=1 ... Sabtu=6'],
            ['jumat_blokir_mulai',   '11:30',                     'Jeda Jumat (soft constraint, bukan larangan mutlak)'],
            ['jumat_blokir_selesai', '13:00',                     'Akhir jeda Jumat'],
            ['nama_universitas',     'Universitas Cokroaminoto Palopo', null],
            ['nama_fakultas',        'Fakultas Teknik Komputer',  null],
            ['nama_prodi',           'Informatika',               null],
            ['dekan_nama',           'Toxyer, S.Kom., M.Pd.',     'Penandatangan PDF'],
            ['dekan_nidn',           '',                          'PERLU DIVERIFIKASI: PDF memuat dua NIDN berbeda (0000000002 dan 0000000003)'],
            ['kaprodi_nama',         'Bojqf Hot Kpaysot, S.Kom., M.Kom.', 'Penandatangan PDF'],
            ['kaprodi_nidn',         '0000000001',                null],
        ];

        foreach ($data as [$kunci, $nilai, $ket]) {
            KonfigurasiPenjadwalan::updateOrCreate(['kunci' => $kunci], ['nilai' => $nilai, 'keterangan' => $ket]);
        }
    }
}
