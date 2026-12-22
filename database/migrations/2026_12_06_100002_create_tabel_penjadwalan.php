<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Penugasan = unit yang dijadwalkan: (mata kuliah + dosen + satu/lebih kelas).
        // Satu penugasan dapat mencakup banyak kelas (kelas gabungan, Agama "Gab. A - B").
        Schema::create('penugasan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tahun_akademik_id')->constrained('tahun_akademik')->cascadeOnDelete();
            $t->foreignId('mata_kuliah_id')->constrained('mata_kuliah')->restrictOnDelete();
            $t->foreignId('dosen_id')->nullable()->constrained('dosen')->nullOnDelete(); // null = belum ada pengampu
            $t->string('label', 120)->nullable();           // mis. "ISLAM 1A (Gab. A - B)"
            $t->unsignedTinyInteger('sks_override')->nullable();
            $t->enum('status_verifikasi', ['terverifikasi', 'perlu_verifikasi'])->default('terverifikasi');
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->index(['tahun_akademik_id', 'dosen_id']);
        });

        Schema::create('penugasan_kelas', function (Blueprint $t) {
            $t->foreignId('penugasan_id')->constrained('penugasan')->cascadeOnDelete();
            $t->foreignId('kelas_id')->constrained('kelas')->cascadeOnDelete();
            $t->primary(['penugasan_id', 'kelas_id']);
            $t->index('kelas_id');
        });

        Schema::create('simulasi_jadwal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tahun_akademik_id')->constrained('tahun_akademik')->cascadeOnDelete();
            $t->string('nama', 120);
            $t->string('cakupan', 60);                       // "semester 3", "semua"
            $t->json('parameter')->nullable();
            $t->json('metrik')->nullable();                  // jumlah berhasil, konflik, skor kualitas, dll
            $t->enum('status', ['draft', 'dipilih', 'diarsipkan'])->default('draft');
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('jadwal', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tahun_akademik_id')->constrained('tahun_akademik')->cascadeOnDelete();
            $t->foreignId('penugasan_id')->constrained('penugasan')->cascadeOnDelete();
            $t->foreignId('mata_kuliah_id')->constrained('mata_kuliah')->restrictOnDelete();
            $t->foreignId('dosen_id')->nullable()->constrained('dosen')->nullOnDelete();
            $t->foreignId('ruangan_id')->nullable()->constrained('ruangan')->nullOnDelete();
            $t->unsignedTinyInteger('hari');                 // 1=Senin ... 6=Sabtu
            $t->time('jam_mulai');
            $t->time('jam_selesai');
            // Siklus: draft -> under_review -> approved -> published; revised/archived untuk versi lama
            $t->enum('status', ['draft', 'under_review', 'approved', 'published', 'revised', 'archived'])->default('draft');
            $t->boolean('is_terkunci')->default(false);
            $t->unsignedInteger('versi')->default(1);
            $t->foreignId('simulasi_id')->nullable()->constrained('simulasi_jadwal')->cascadeOnDelete(); // null = jadwal resmi
            $t->enum('sumber', ['manual', 'otomatis', 'impor'])->default('manual');
            $t->text('catatan')->nullable();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();

            // Indeks untuk pemeriksaan bentrok (interval waktu pada hari yang sama)
            $t->index(['dosen_id', 'hari', 'jam_mulai']);
            $t->index(['ruangan_id', 'hari', 'jam_mulai']);
            $t->index(['simulasi_id', 'status']);
        });

        // Syarat wajib: jam selesai > jam mulai, dijaga sampai level database (MySQL 8 / MariaDB 10.2+).
        // SQLite (dipakai pengujian otomatis) tidak mendukung ALTER ... ADD CONSTRAINT, jadi dilewati.
        if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE jadwal ADD CONSTRAINT chk_jadwal_jam CHECK (jam_selesai > jam_mulai)');
        }

        Schema::create('jadwal_kelas', function (Blueprint $t) {
            $t->foreignId('jadwal_id')->constrained('jadwal')->cascadeOnDelete();
            $t->foreignId('kelas_id')->constrained('kelas')->cascadeOnDelete();
            $t->primary(['jadwal_id', 'kelas_id']);
            $t->index('kelas_id');
        });

        // Default dosen bisa kapan saja. Baris di sini = pengecualian atau preferensi.
        Schema::create('ketersediaan_dosen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('dosen_id')->constrained('dosen')->cascadeOnDelete();
            $t->unsignedTinyInteger('hari');
            $t->time('jam_mulai');
            $t->time('jam_selesai');
            $t->enum('tipe', ['tidak_bisa', 'preferensi'])->default('tidak_bisa');
            $t->string('keterangan')->nullable();
            $t->timestamps();
            $t->index(['dosen_id', 'hari']);
        });

        Schema::create('ketersediaan_ruangan', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ruangan_id')->constrained('ruangan')->cascadeOnDelete();
            $t->unsignedTinyInteger('hari');
            $t->time('jam_mulai');
            $t->time('jam_selesai');
            $t->string('keterangan')->nullable();            // mis. "tidak tersedia (perbaikan)"
            $t->timestamps();
            $t->index(['ruangan_id', 'hari']);
        });

        Schema::create('konfigurasi_penjadwalan', function (Blueprint $t) {
            $t->id();
            $t->string('kunci', 60)->unique();
            $t->text('nilai');
            $t->string('keterangan')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('konfigurasi_penjadwalan');
        Schema::dropIfExists('ketersediaan_ruangan');
        Schema::dropIfExists('ketersediaan_dosen');
        Schema::dropIfExists('jadwal_kelas');
        Schema::dropIfExists('jadwal');
        Schema::dropIfExists('simulasi_jadwal');
        Schema::dropIfExists('penugasan_kelas');
        Schema::dropIfExists('penugasan');
    }
};
