<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Tahap 10C-1: peran "pimpinan" (Wakil Rektor Bidang Akademik, Dekan) dan kolom jabatan pada akun. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('jabatan', 100)->nullable()->after('email');
        });

        // Database yang sudah berjalan tidak perlu menjalankan seeder ulang
        $sudah = DB::table('roles')->where('nama', 'pimpinan')->exists();
        if (! $sudah) {
            DB::table('roles')->insert(['nama' => 'pimpinan', 'label' => 'Pimpinan', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        $id = DB::table('roles')->where('nama', 'pimpinan')->value('id');
        if ($id) {
            DB::table('users')->where('role_id', $id)->delete();
            DB::table('roles')->where('id', $id)->delete();
        }

        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('jabatan');
        });
    }
};
