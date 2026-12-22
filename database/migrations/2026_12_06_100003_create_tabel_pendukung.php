<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pengumuman', function (Blueprint $t) {
            $t->id();
            $t->string('judul', 200);
            $t->text('isi');
            $t->enum('jenis', ['perubahan_jadwal', 'perubahan_ruangan', 'perubahan_dosen', 'pembatalan', 'informasi'])
                ->default('informasi');
            $t->enum('target', ['semua', 'mahasiswa', 'dosen', 'kelas'])->default('semua');
            $t->foreignId('kelas_id')->nullable()->constrained('kelas')->nullOnDelete();
            $t->foreignId('dibuat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('dipublikasikan_pada')->nullable();
            $t->timestamps();
        });

        // Tabel standar notifikasi database Laravel (dipakai pada Tahap 8)
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        // Audit log umum: siapa, melakukan apa, pada data apa, kapan.
        // Persetujuan khusus publikasi jadwal bentrok juga dicatat di sini (aksi = 'persetujuan_bentrok').
        Schema::create('activity_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('aksi', 40);                          // login|logout|tambah|ubah|hapus|generate|kunci|setujui|publikasi|...
            $t->nullableMorphs('subjek');                    // subjek_type, subjek_id -> model yang berubah
            $t->string('deskripsi')->nullable();
            $t->json('data_lama')->nullable();
            $t->json('data_baru')->nullable();
            $t->string('ip_address', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['aksi', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('pengumuman');
    }
};
