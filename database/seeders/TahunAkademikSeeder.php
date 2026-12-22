<?php

namespace Database\Seeders;

use App\Models\Semester;
use App\Models\TahunAkademik;
use Illuminate\Database\Seeder;

class TahunAkademikSeeder extends Seeder
{
    public function run(): void
    {
        $ta = TahunAkademik::updateOrCreate(
            ['kode' => '2026/2027', 'periode' => 'ganjil'],
            ['is_aktif' => true]
        );

        // PDF memuat semester 1 sampai 7 (ganjil: 1,3,5,7 | genap: 2,4,6). Disediakan 1..8.
        foreach (range(1, 8) as $n) {
            Semester::updateOrCreate(
                ['tahun_akademik_id' => $ta->id, 'angka' => $n],
                ['nama' => "Semester $n"]
            );
        }
    }
}
