<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Daftar jabatan struktural beserta SKS wajibnya (dikelola admin di Pengaturan > SKS Wajib Dosen)
        Schema::create('jabatan_struktural', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 80)->unique();
            $t->unsignedTinyInteger('sks_wajib');
            $t->string('keterangan', 255)->nullable();
            $t->timestamps();
        });

        Schema::table('dosen', function (Blueprint $t) {
            $t->enum('kategori', ['tetap_prodi', 'tetap_luar_prodi', 'luar_biasa'])->nullable()->after('nama_kunci');
            $t->string('kualifikasi', 5)->nullable()->after('kategori');              // S1 | S2 | S3
            $t->string('kode_status', 10)->nullable()->after('kualifikasi');           // DTY, DTU, DK, DPK, ... (isian bebas)
            $t->string('jabatan_fungsional', 30)->nullable()->after('kode_status');
            $t->foreignId('jabatan_struktural_id')->nullable()->after('jabatan_fungsional')->constrained('jabatan_struktural')->nullOnDelete();
            $t->unsignedTinyInteger('sks_wajib_khusus')->nullable()->after('jabatan_struktural_id');   // pengecualian per dosen
            $t->string('alasan_sks_khusus', 255)->nullable()->after('sks_wajib_khusus');
        });
    }

    public function down(): void
    {
        Schema::table('dosen', function (Blueprint $t) {
            $t->dropConstrainedForeignId('jabatan_struktural_id');
            $t->dropColumn(['kategori', 'kualifikasi', 'kode_status', 'jabatan_fungsional', 'sks_wajib_khusus', 'alasan_sks_khusus']);
        });
        Schema::dropIfExists('jabatan_struktural');
    }
};
