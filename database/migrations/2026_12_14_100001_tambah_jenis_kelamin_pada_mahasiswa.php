<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Jenis kelamin mahasiswa (L = laki-laki, P = perempuan). Nullable agar data lama/impor tetap sah. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mahasiswa', fn (Blueprint $t) => $t->enum('jenis_kelamin', ['L', 'P'])->nullable()->after('nama'));
    }

    public function down(): void
    {
        Schema::table('mahasiswa', fn (Blueprint $t) => $t->dropColumn('jenis_kelamin'));
    }
};
