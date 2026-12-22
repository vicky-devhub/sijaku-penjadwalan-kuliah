<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            AdminSeeder::class,
            TahunAkademikSeeder::class,
            KonfigurasiSeeder::class,
            JabatanStrukturalSeeder::class,
            PenggunaUjiSeeder::class,   // hanya berjalan di APP_ENV=local
        ]);
    }
}
