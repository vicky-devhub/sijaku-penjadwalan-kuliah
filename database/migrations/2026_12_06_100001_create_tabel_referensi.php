<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('nama', 20)->unique();   // admin | dosen | mahasiswa
            $t->string('label', 50);
            $t->timestamps();
        });

        // Perluas tabel users bawaan Laravel: login memakai username (NIM / NIDN / admin)
        Schema::table('users', function (Blueprint $t) {
            $t->string('username', 50)->unique()->after('name');
            $t->foreignId('role_id')->nullable()->after('username')->constrained('roles')->nullOnDelete();
            $t->boolean('is_aktif')->default(true)->after('password');
            $t->string('email')->nullable()->change();
        });

        // Satu baris = satu periode (mis. 2026/2027 Ganjil)
        Schema::create('tahun_akademik', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 9);                          // 2026/2027
            $t->enum('periode', ['ganjil', 'genap']);
            $t->date('tanggal_mulai')->nullable();
            $t->date('tanggal_selesai')->nullable();
            $t->boolean('is_aktif')->default(false);
            $t->timestamps();
            $t->unique(['kode', 'periode']);
        });

        // Tingkat semester (1..8) pada suatu tahun akademik
        Schema::create('semester', function (Blueprint $t) {
            $t->id();
            $t->foreignId('tahun_akademik_id')->constrained('tahun_akademik')->cascadeOnDelete();
            $t->unsignedTinyInteger('angka');               // 1..8
            $t->string('nama', 30);
            $t->timestamps();
            $t->unique(['tahun_akademik_id', 'angka']);
        });

        Schema::create('dosen', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $t->string('nidn', 20)->nullable()->unique();
            $t->string('nama_lengkap', 150);                // beserta gelar, sudah dinormalisasi
            $t->string('nama_kunci', 150)->unique();        // huruf kecil tanpa gelar/tanda baca, untuk deteksi duplikat
            $t->string('email')->nullable();
            $t->string('no_hp', 20)->nullable();
            $t->enum('status_verifikasi', ['terverifikasi', 'perlu_verifikasi'])->default('perlu_verifikasi');
            $t->text('catatan')->nullable();
            $t->timestamps();
        });

        Schema::create('ruangan', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 20)->unique();               // LAB3, B7, H1 (tanpa spasi)
            $t->string('nama', 60);
            $t->enum('jenis', ['kelas', 'lab'])->default('kelas');
            $t->unsignedSmallInteger('kapasitas')->nullable();
            $t->boolean('is_aktif')->default(true);
            $t->enum('status_verifikasi', ['terverifikasi', 'perlu_verifikasi'])->default('perlu_verifikasi');
            $t->timestamps();
        });

        Schema::create('mata_kuliah', function (Blueprint $t) {
            $t->id();
            $t->string('kode', 20)->nullable()->unique();   // PDF tidak memuat kode MK -> diisi admin
            $t->string('nama', 150);
            $t->string('nama_kunci', 150);
            $t->unsignedTinyInteger('sks');
            $t->enum('jenis_ruangan', ['kelas', 'lab'])->default('kelas');
            // Mahasiswa hanya mengikuti MK agama sesuai agamanya
            $t->enum('agama_khusus', ['islam', 'protestan', 'katolik', 'hindu'])->nullable();
            $t->boolean('wajib')->default(true);
            $t->enum('status_verifikasi', ['terverifikasi', 'perlu_verifikasi'])->default('perlu_verifikasi');
            $t->text('catatan')->nullable();
            $t->timestamps();
            $t->unique(['nama_kunci', 'sks']);
        });

        Schema::create('kelas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('semester_id')->constrained('semester')->cascadeOnDelete();
            $t->string('kode', 40);                         // "3A", "Infor. 1A", "5 JAR 1", "7 GAB 2 MUL"
            $t->string('nama', 80);
            $t->enum('tipe', ['reguler', 'konsentrasi', 'gabungan'])->default('reguler');
            $t->string('konsentrasi', 10)->nullable();      // JAR | MUL | RPL | SIG | WEB
            $t->unsignedTinyInteger('kelompok')->nullable();
            $t->unsignedSmallInteger('jumlah_mhs')->nullable();
            $t->foreignId('ruang_tetap_id')->nullable()->constrained('ruangan')->nullOnDelete();
            $t->timestamps();
            $t->unique(['semester_id', 'kode']);
        });

        Schema::create('mahasiswa', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->unique()->constrained('users')->nullOnDelete();
            $t->string('nim', 20)->unique();
            $t->string('nama', 120);
            $t->foreignId('kelas_id')->nullable()->constrained('kelas')->nullOnDelete();
            $t->enum('agama', ['islam', 'protestan', 'katolik', 'hindu', 'lainnya'])->nullable();
            $t->unsignedSmallInteger('angkatan')->nullable();
            $t->timestamps();
        });

        // Akses kelas tambahan yang diberikan admin kepada mahasiswa
        Schema::create('mahasiswa_kelas_tambahan', function (Blueprint $t) {
            $t->foreignId('mahasiswa_id')->constrained('mahasiswa')->cascadeOnDelete();
            $t->foreignId('kelas_id')->constrained('kelas')->cascadeOnDelete();
            $t->primary(['mahasiswa_id', 'kelas_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mahasiswa_kelas_tambahan');
        Schema::dropIfExists('mahasiswa');
        Schema::dropIfExists('kelas');
        Schema::dropIfExists('mata_kuliah');
        Schema::dropIfExists('ruangan');
        Schema::dropIfExists('dosen');
        Schema::dropIfExists('semester');
        Schema::dropIfExists('tahun_akademik');
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('role_id');
            $t->dropColumn(['username', 'is_aktif']);
        });
        Schema::dropIfExists('roles');
    }
};
