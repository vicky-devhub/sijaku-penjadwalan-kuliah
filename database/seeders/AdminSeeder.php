<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminSeeder extends Seeder
{
    public function run(): void
    {
        // Password awal dibaca dari .env (ADMIN_PASSWORD). WAJIB diganti setelah login pertama.
        User::updateOrCreate(
            ['username' => 'admin'],
            [
                'name'     => 'Administrator Prodi Informatika',
                'password' => env('ADMIN_PASSWORD', 'GantiPasswordIni#2026'), // di-hash otomatis oleh cast 'hashed'
                'role_id'  => Role::where('nama', 'admin')->value('id'),
                'is_aktif' => true,
            ]
        );
    }
}
