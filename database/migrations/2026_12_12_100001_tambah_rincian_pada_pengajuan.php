<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 10D-3: salinan rincian jadwal saat diajukan, agar riwayat tetap dapat dilihat setelah diputuskan. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_jadwal', fn (Blueprint $t) => $t->json('rincian')->nullable());
    }

    public function down(): void
    {
        Schema::table('pengajuan_jadwal', fn (Blueprint $t) => $t->dropColumn('rincian'));
    }
};
