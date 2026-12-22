<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tahap 10C-3: saran dari pimpinan kepada program studi, beserta balasannya. Nama pengirim disalin agar riwayat tetap terbaca bila akun dihapus. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saran', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('nama_pengirim', 150);
            $t->string('jabatan_pengirim', 100)->nullable();
            $t->string('judul', 200);
            $t->string('kategori', 30);
            $t->text('isi');
            $t->foreignId('dosen_id')->nullable()->constrained('dosen')->nullOnDelete();
            $t->foreignId('mata_kuliah_id')->nullable()->constrained('mata_kuliah')->nullOnDelete();
            $t->string('status', 20)->default('baru');             // baru | dibaca | ditindaklanjuti
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });

        Schema::create('saran_balasan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('saran_id')->constrained('saran')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('nama', 150);
            $t->text('isi');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saran_balasan');
        Schema::dropIfExists('saran');
    }
};
