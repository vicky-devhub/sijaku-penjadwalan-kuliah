<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Mahasiswa extends Model
{
    protected $table = 'mahasiswa';
    protected $guarded = ['id'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function kelas(): BelongsTo { return $this->belongsTo(Kelas::class); }

    public function kelasTambahan(): BelongsToMany
    {
        return $this->belongsToMany(Kelas::class, 'mahasiswa_kelas_tambahan', 'mahasiswa_id', 'kelas_id');
    }

    public function riwayatKelas(): HasMany
    {
        return $this->hasMany(RiwayatKelasMahasiswa::class, 'mahasiswa_id');
    }

    /** ID semua kelas yang boleh dilihat jadwalnya oleh mahasiswa ini (kelas saat ini, semua periode). */
    public function idKelasDiizinkan(): array
    {
        return $this->kelasTambahan()->pluck('kelas.id')->push($this->kelas_id)->filter()->unique()->values()->all();
    }

    /**
     * ID kelas mahasiswa ini pada satu periode: catatan riwayat periode itu
     * ditambah kelas saat ini yang memang milik periode tersebut.
     */
    public function idKelasPeriode(TahunAkademik $ta): array
    {
        $riwayat = $this->riwayatKelas()->where('tahun_akademik_id', $ta->id)->pluck('kelas_id');
        $sekarang = Kelas::whereIn('id', $this->idKelasDiizinkan())
            ->whereHas('semester', fn ($q) => $q->where('tahun_akademik_id', $ta->id))
            ->pluck('id');

        return $riwayat->merge($sekarang)->unique()->values()->all();
    }

    /** Periode yang punya catatan kelas mahasiswa ini (terbaru lebih dulu). */
    public function periodeBerkelas()
    {
        $idKelas = $this->idKelasDiizinkan();
        $dariRiwayat = $this->riwayatKelas()->pluck('tahun_akademik_id');
        $dariSekarang = Semester::whereIn('id', Kelas::whereIn('id', $idKelas)->pluck('semester_id'))->pluck('tahun_akademik_id');

        return TahunAkademik::whereIn('id', $dariRiwayat->merge($dariSekarang)->unique()->all())
            ->orderByDesc('kode')->orderByDesc('periode')->get();
    }

    /**
     * Samakan riwayat dengan kelas saat ini. Hanya periode yang kelasnya ada saat ini yang ditulis ulang;
     * periode lain dibiarkan sehingga riwayat periode lama tidak hilang ketika kelas diganti ke periode baru.
     * Panggil setelah kelas utama dan kelas tambahan disimpan.
     */
    public function sinkronRiwayatKelas(): void
    {
        $kelas = Kelas::with('semester')
            ->whereIn('id', $this->idKelasDiizinkan())
            ->get()
            ->groupBy(fn (Kelas $k) => $k->semester->tahun_akademik_id);

        foreach ($kelas as $idTa => $daftar) {
            $this->riwayatKelas()->where('tahun_akademik_id', $idTa)
                ->whereNotIn('kelas_id', $daftar->pluck('id'))->delete();

            foreach ($daftar as $k) {
                $this->riwayatKelas()->updateOrCreate(
                    ['tahun_akademik_id' => $idTa, 'kelas_id' => $k->id],
                    ['jenis' => $k->id === $this->kelas_id ? 'utama' : 'tambahan'],
                );
            }
        }
    }
}
