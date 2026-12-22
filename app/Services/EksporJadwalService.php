<?php

namespace App\Services;

use App\Models\Jadwal;
use App\Models\TahunAkademik;
use Illuminate\Support\Collection;

/** Menyusun data ekspor jadwal resmi (Excel, CSV, PDF). */
class EksporJadwalService
{
    /** Kolom 1-8 sengaja sama dengan format impor, agar hasil ekspor bisa diimpor ulang. */
    public const JUDUL = ['Kelas', 'Mata Kuliah', 'SKS', 'Hari', 'Jam Mulai', 'Jam Selesai', 'Ruangan', 'Dosen', 'Semester', 'Status'];

    /** @param array{semester?:?int,kelas_id?:?int,dosen_id?:?int,status?:?string} $f */
    public function jadwal(TahunAkademik $ta, array $f = []): Collection
    {
        return Jadwal::resmi()
            ->where('tahun_akademik_id', $ta->id)
            ->when($f['status'] ?? null, fn ($q, $v) => is_array($v) ? $q->whereIn('status', $v) : $q->where('status', $v),
                fn ($q) => $q->whereNotIn('status', ConflictDetectionService::STATUS_DIABAIKAN))
            ->when($f['dosen_id'] ?? null, fn ($q, $v) => $q->where('dosen_id', $v))
            ->when($f['kelas_id'] ?? null, fn ($q, $v) => $q->whereHas('kelas', fn ($w) => $w->where('kelas.id', $v)))
            ->when($f['semester'] ?? null, fn ($q, $v) => $q->whereHas('kelas.semester', fn ($w) => $w->where('angka', $v)))
            ->with(['mataKuliah', 'dosen', 'ruangan', 'kelas.semester', 'penugasan.mataKuliah'])
            ->orderBy('hari')->orderBy('jam_mulai')->get();
    }

    /** @return array<int,array<int,string|int>> */
    public function baris(Collection $jadwal): array
    {
        return $jadwal->map(fn (Jadwal $j) => [
            $j->kelas->sortBy('kode')->pluck('kode')->implode(', '),
            $j->mataKuliah->nama,
            $j->penugasan->sks_efektif,
            $j->nama_hari,
            substr($j->jam_mulai, 0, 5),
            substr($j->jam_selesai, 0, 5),
            $j->ruangan?->kode ?? '',
            $j->dosen?->nama_lengkap ?? '',
            $j->kelas->pluck('semester.angka')->unique()->sort()->implode(', '),
            $j->label_status,
        ])->all();
    }

    public static function namaBerkas(TahunAkademik $ta, string $awal, string $ekstensi): string
    {
        $kode = preg_replace('/[^A-Za-z0-9]+/', '-', $ta->kode . '-' . $ta->periode);

        return "$awal-$kode.$ekstensi";
    }
}
