<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Beban mengajar yang tidak ada di jadwal prodi ini (mis. mengajar di prodi lain). Ikut dihitung pada Rekap SKS Dosen.
        Schema::create('beban_tambahan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tahun_akademik_id')->constrained('tahun_akademik')->cascadeOnDelete();
            $t->foreignId('dosen_id')->constrained('dosen')->cascadeOnDelete();
            $t->string('mata_kuliah', 150);
            $t->string('kelas', 80)->nullable();
            $t->unsignedSmallInteger('jumlah_peserta')->nullable();
            $t->unsignedTinyInteger('sks');
            $t->string('prodi', 60);
            $t->string('catatan', 255)->nullable();
            $t->timestamps();
            $t->index(['tahun_akademik_id', 'dosen_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beban_tambahan');
    }
};
