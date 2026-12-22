<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat kelas mahasiswa per tahun akademik.
 *
 * Kolom mahasiswa.kelas_id dan tabel mahasiswa_kelas_tambahan tetap menyimpan kelas SAAT INI.
 * Tabel ini menyimpan kelas pada setiap periode, sehingga jadwal periode lama tetap dapat dilihat
 * setelah kelas mahasiswa diganti. Satu kelas milik tepat satu tahun akademik (lewat semester).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mahasiswa_kelas_periode', function (Blueprint $t) {
            $t->id();
            $t->foreignId('mahasiswa_id')->constrained('mahasiswa')->cascadeOnDelete();
            $t->foreignId('tahun_akademik_id')->constrained('tahun_akademik')->cascadeOnDelete();
            $t->foreignId('kelas_id')->constrained('kelas')->cascadeOnDelete();
            $t->enum('jenis', ['utama', 'tambahan'])->default('utama');
            $t->timestamps();
            $t->unique(['mahasiswa_id', 'tahun_akademik_id', 'kelas_id'], 'mkp_unik');
            $t->index(['tahun_akademik_id', 'kelas_id']);
        });

        // Isi awal dari kelas yang sekarang tercatat pada tiap mahasiswa.
        $sekarang = now();

        $utama = DB::table('mahasiswa')
            ->join('kelas', 'kelas.id', '=', 'mahasiswa.kelas_id')
            ->join('semester', 'semester.id', '=', 'kelas.semester_id')
            ->select('mahasiswa.id as mahasiswa_id', 'semester.tahun_akademik_id', 'kelas.id as kelas_id')
            ->get();
        foreach ($utama->chunk(500) as $potong) {
            DB::table('mahasiswa_kelas_periode')->insert($potong->map(fn ($r) => [
                'mahasiswa_id' => $r->mahasiswa_id, 'tahun_akademik_id' => $r->tahun_akademik_id,
                'kelas_id' => $r->kelas_id, 'jenis' => 'utama', 'created_at' => $sekarang, 'updated_at' => $sekarang,
            ])->all());
        }

        $tambahan = DB::table('mahasiswa_kelas_tambahan as mt')
            ->join('kelas', 'kelas.id', '=', 'mt.kelas_id')
            ->join('semester', 'semester.id', '=', 'kelas.semester_id')
            ->leftJoin('mahasiswa_kelas_periode as mp', function ($j) {
                $j->on('mp.mahasiswa_id', '=', 'mt.mahasiswa_id')->on('mp.kelas_id', '=', 'mt.kelas_id');
            })
            ->whereNull('mp.id')
            ->select('mt.mahasiswa_id', 'semester.tahun_akademik_id', 'kelas.id as kelas_id')
            ->get();
        foreach ($tambahan->chunk(500) as $potong) {
            DB::table('mahasiswa_kelas_periode')->insert($potong->map(fn ($r) => [
                'mahasiswa_id' => $r->mahasiswa_id, 'tahun_akademik_id' => $r->tahun_akademik_id,
                'kelas_id' => $r->kelas_id, 'jenis' => 'tambahan', 'created_at' => $sekarang, 'updated_at' => $sekarang,
            ])->all());
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('mahasiswa_kelas_periode');
    }
};
