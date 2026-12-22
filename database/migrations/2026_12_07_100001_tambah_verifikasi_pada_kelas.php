<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kelas dari PDF kadang memuat label meragukan (mis. 2H muncul dua kali), jadi perlu penanda verifikasi.
        Schema::table('kelas', function (Blueprint $t) {
            $t->enum('status_verifikasi', ['terverifikasi', 'perlu_verifikasi'])->default('terverifikasi')->after('ruang_tetap_id');
            $t->text('catatan')->nullable()->after('status_verifikasi');
        });
    }

    public function down(): void
    {
        Schema::table('kelas', function (Blueprint $t) {
            $t->dropColumn(['status_verifikasi', 'catatan']);
        });
    }
};
