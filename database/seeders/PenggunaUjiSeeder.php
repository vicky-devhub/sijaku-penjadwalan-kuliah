<?php

namespace Database\Seeders;

use App\Models\Dosen;
use App\Models\Mahasiswa;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * AKUN PENGUJIAN (DUMMY) - bukan data resmi. Hanya dibuat di lingkungan lokal.
 * Hapus akun ini sebelum aplikasi dipakai sungguhan.
 */
class PenggunaUjiSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $dosenUser = User::updateOrCreate(
            ['username' => 'dosen.uji'],
            [
                'name'     => 'DOSEN UJI (DUMMY)',
                'password' => 'password-uji',
                'role_id'  => Role::where('nama', 'dosen')->value('id'),
                'is_aktif' => true,
            ]
        );

        Dosen::updateOrCreate(
            ['user_id' => $dosenUser->id],
            [
                'nama_lengkap'      => 'DOSEN UJI (DUMMY)',
                'nama_kunci'        => 'dosen uji dummy',
                'status_verifikasi' => 'perlu_verifikasi',
                'catatan'           => 'AKUN PENGUJIAN - hapus sebelum produksi',
            ]
        );

        $mhsUser = User::updateOrCreate(
            ['username' => '000000001'],
            [
                'name'     => 'MAHASISWA UJI (DUMMY)',
                'password' => 'password-uji',
                'role_id'  => Role::where('nama', 'mahasiswa')->value('id'),
                'is_aktif' => true,
            ]
        );

        Mahasiswa::updateOrCreate(
            ['user_id' => $mhsUser->id],
            ['nim' => '000000001', 'nama' => 'MAHASISWA UJI (DUMMY)', 'agama' => 'islam']
        );
    }
}
