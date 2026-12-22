<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 10D-1: pengajuan persetujuan jadwal per semester. Jadwal yang sedang diajukan menyimpan pengajuan_id. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengajuan_jadwal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tahun_akademik_id')->constrained('tahun_akademik')->cascadeOnDelete();
            $t->unsignedTinyInteger('semester');
            $t->string('status', 20)->default('menunggu')->index();   // menunggu | disetujui | ditolak | dibatalkan
            $t->unsignedBigInteger('diajukan_oleh')->nullable();
            $t->string('nama_pengaju', 150)->nullable();
            $t->text('catatan_pengaju')->nullable();
            $t->unsignedInteger('jumlah_jadwal')->default(0);
            $t->unsignedBigInteger('diputuskan_oleh')->nullable();
            $t->string('nama_pemutus', 150)->nullable();
            $t->string('jabatan_pemutus', 100)->nullable();
            $t->text('catatan_putusan')->nullable();
            $t->timestamp('diputuskan_pada')->nullable();
            $t->timestamps();
        });

        Schema::table('jadwal', function (Blueprint $t) {
            $t->unsignedBigInteger('pengajuan_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('jadwal', fn (Blueprint $t) => $t->dropColumn('pengajuan_id'));
        Schema::dropIfExists('pengajuan_jadwal');
    }
};
