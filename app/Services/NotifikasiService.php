<?php

namespace App\Services;

use App\Models\Jadwal;
use App\Models\Mahasiswa;
use App\Models\Pengumuman;
use App\Models\User;
use App\Notifications\JadwalDiperbarui;
use App\Notifications\JadwalPimpinanNotifikasi;
use App\Notifications\PengumumanBaru;
use Illuminate\Database\Eloquent\Collection as KoleksiEloquent;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** Menentukan siapa yang diberi tahu, lalu mengirim notifikasi database. */
class NotifikasiService
{
    private const AGAMA_DIKENAL = ['islam', 'protestan', 'katolik', 'hindu'];

    /** @return int jumlah penerima */
    public function pengumumanBaru(Pengumuman $p): int
    {
        $penerima = collect();

        if (in_array($p->target, ['semua', 'dosen'], true)) {
            $penerima = $penerima->merge(User::where('is_aktif', true)->whereHas('dosen')->get());
        }
        if (in_array($p->target, ['semua', 'mahasiswa'], true)) {
            $penerima = $penerima->merge(User::where('is_aktif', true)->whereHas('mahasiswa')->get());
        }
        if ($p->target === 'kelas' && $p->kelas_id) {
            $penerima = $penerima->merge(
                User::where('is_aktif', true)->whereHas('mahasiswa', function ($q) use ($p) {
                    $q->where('kelas_id', $p->kelas_id)
                        ->orWhereHas('kelasTambahan', fn ($w) => $w->where('kelas.id', $p->kelas_id));
                })->get()
            );
        }

        $penerima = $penerima->unique('id')->values();
        if ($penerima->isNotEmpty()) {
            Notification::send($penerima, new PengumumanBaru($p));
        }

        return $penerima->count();
    }

    /** Hapus notifikasi pengumuman yang ditarik atau dihapus (dari semua penerima). @return int jumlah yang dihapus */
    public function cabutPengumuman(Pengumuman $p): int
    {
        return DatabaseNotification::where('type', PengumumanBaru::class)->where('data->pengumuman_id', $p->id)->delete();
    }

    /**
     * Beri tahu dosen pengampu dan mahasiswa terkait bahwa jadwal terbit / dicabut.
     * Satu notifikasi per penerima, berisi ringkasan seluruh jadwalnya yang berubah.
     *
     * @param  KoleksiEloquent<int,Jadwal>  $jadwal
     * @return int jumlah penerima
     */
    public function jadwalBerubah(KoleksiEloquent $jadwal, string $jenis): int
    {
        if ($jadwal->isEmpty()) {
            return 0;
        }
        $jadwal->loadMissing(['mataKuliah', 'kelas', 'dosen']);
        $kirim = 0;

        // Dosen
        foreach ($jadwal->whereNotNull('dosen_id')->groupBy('dosen_id') as $milikDosen) {
            $user = $milikDosen->first()->dosen?->user;
            // Dosen yang akunnya akun pimpinan menerima satu notifikasi gabungan (lihat kabarkanPimpinan), bukan dua.
            if ($user && $user->is_aktif && ! $user->hasRole('pimpinan')) {
                $this->kirim($user, $jenis, $milikDosen);
                $kirim++;
            }
        }

        // Mahasiswa: menurut kelas utama dan kelas tambahan, dengan aturan agama yang sama seperti tampilan jadwal
        $perKelas = [];
        foreach ($jadwal as $j) {
            foreach ($j->kelas as $k) {
                $perKelas[$k->id][] = $j;
            }
        }
        if ($perKelas) {
            $idKelas = array_keys($perKelas);
            $mahasiswa = Mahasiswa::with(['user', 'kelasTambahan'])
                ->whereNotNull('user_id')
                ->where(fn ($q) => $q->whereIn('kelas_id', $idKelas)->orWhereHas('kelasTambahan', fn ($w) => $w->whereIn('kelas.id', $idKelas)))
                ->get();

            foreach ($mahasiswa as $m) {
                if (! $m->user?->is_aktif) {
                    continue;
                }
                $kelasSaya = $m->kelasTambahan->pluck('id')->push($m->kelas_id)->filter()->unique();
                $agama = in_array($m->agama, self::AGAMA_DIKENAL, true) ? $m->agama : null;

                $milikSaya = collect($kelasSaya)->flatMap(fn ($id) => $perKelas[$id] ?? [])->unique('id')
                    ->filter(function (Jadwal $j) use ($agama) {
                        $khusus = $j->mataKuliah?->agama_khusus;

                        return $khusus === null || $khusus === $agama;
                    })->values();

                if ($milikSaya->isNotEmpty()) {
                    $this->kirim($m->user, $jenis, $milikSaya);
                    $kirim++;
                }
            }
        }

        return $kirim + $this->kabarkanPimpinan($jadwal, $jenis);
    }

    /** Semua akun pimpinan aktif menerima satu ringkasan (jumlah jadwal dan semester yang terkena). @return int jumlah pimpinan */
    private function kabarkanPimpinan(KoleksiEloquent $jadwal, string $jenis): int
    {
        $pimpinan = User::with('dosen')->where('is_aktif', true)->whereHas('role', fn ($q) => $q->where('nama', 'pimpinan'))->get();
        if ($pimpinan->isEmpty()) {
            return 0;
        }

        $jadwal->loadMissing(['kelas.semester', 'tahunAkademik']);
        $semester = $jadwal->flatMap(fn (Jadwal $j) => $j->kelas->map(fn ($k) => $k->semester?->angka))->filter()->unique()->sort()->values()->all();
        $periode = $jadwal->first()->tahunAkademik?->nama_lengkap ?? '';

        // Pimpinan yang juga dosen: catat berapa jadwal mengajarnya sendiri yang ikut berubah.
        $milikDosen = $jadwal->whereNotNull('dosen_id')->groupBy('dosen_id')->map->count();
        foreach ($pimpinan as $akun) {
            $saya = $akun->dosen ? (int) $milikDosen->get($akun->dosen->id, 0) : 0;
            $akun->notify(new JadwalPimpinanNotifikasi($jenis, $jadwal->count(), $semester, $periode, $saya));
        }

        return $pimpinan->count();
    }

    private function kirim(User $user, string $jenis, Collection $jadwal): void
    {
        $contoh = $jadwal->take(3)->map(fn (Jadwal $j) => ($j->mataKuliah?->nama ?? 'Mata kuliah') . ' (' . ($j->nama_hari ?? '-') . ' ' . substr((string) $j->jam_mulai, 0, 5) . ')')->all();
        $user->notify(new JadwalDiperbarui($jenis, $jadwal->count(), $contoh));
    }
}
