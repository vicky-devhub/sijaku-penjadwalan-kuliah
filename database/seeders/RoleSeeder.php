<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['admin' => 'Administrator', 'dosen' => 'Dosen', 'mahasiswa' => 'Mahasiswa', 'pimpinan' => 'Pimpinan'] as $nama => $label) {
            Role::updateOrCreate(['nama' => $nama], ['label' => $label]);
        }
    }
}
