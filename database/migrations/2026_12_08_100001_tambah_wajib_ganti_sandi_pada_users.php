<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            // true = pengguna wajib mengganti kata sandi sebelum memakai fitur lain (akun baru / kata sandi diatur admin)
            $t->boolean('wajib_ganti_sandi')->default(false)->after('is_aktif');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->dropColumn('wajib_ganti_sandi');
        });
    }
};
