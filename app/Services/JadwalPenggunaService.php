<?php

namespace App\Services;

use App\Models\Dosen;
use App\Models\Jadwal;
use App\Models\Mahasiswa;
use App\Models\Pengumuman;
use App\Models\TahunAkademik;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Jadwal dan pengumuman yang boleh dilihat dosen dan mahasiswa.
 *
 * Aturan keras (satu tempat agar tidak ada jalur yang terlewat):
 *  - hanya jadwal RESMI (bukan simulasi) berstatus PUBLISHED pada tahun akademik aktif;
 *  - dosen hanya melihat jadwal miliknya sendiri;
 *  - mahasiswa hanya melihat jadwal kelasnya (kelas utama + kelas tambahan dari admin);
 *  - mata kuliah Agama hanya tampil bila sesuai agama pada profil mahasiswa.
 */
class JadwalPenggunaService
{
    public const RELASI = ['mataKuliah', 'dosen', 'ruangan', 'kelas', 'penugasan'];

    /** Dasar semua pencarian: resmi, published, periode aktif. */
    private function dasar(?TahunAkademik $ta = null): Builder
    {
        $ta ??= TahunAkademik::aktif();

        return Jadwal::query()
            ->with(self::RELASI)
            ->whereNull('simulasi_id')
            ->where('status', 'published')
            ->where('tahun_akademik_id', $ta?->id ?? 0)
            ->orderBy('hari')->orderBy('jam_mulai');
    }

    public function untukDosen(Dosen $dosen, ?int $hari = null, ?TahunAkademik $ta = null): Collection
    {
        return $this->dasar($ta)
            ->where('dosen_id', $dosen->id)
            ->when($hari, fn ($q, $h) => $q->where('hari', $h))
            ->get();
    }

    public function untukMahasiswa(Mahasiswa $mhs, ?int $hari = null, ?TahunAkademik $ta = null): Collection
    {
        $ta ??= TahunAkademik::aktif();
        $kelasIds = $ta ? $mhs->idKelasPeriode($ta) : [];
        if (! $kelasIds) {
            return collect();
        }

        $agama = in_array($mhs->agama, ['islam', 'protestan', 'katolik', 'hindu'], true) ? $mhs->agama : null;

        return $this->dasar($ta)
            ->whereHas('kelas', fn ($q) => $q->whereIn('kelas.id', $kelasIds))
            ->whereHas('mataKuliah', function ($q) use ($agama) {
                $q->where(function ($w) use ($agama) {
                    $w->whereNull('agama_khusus');
                    if ($agama) {
                        $w->orWhere('agama_khusus', $agama);
                    }
                });
            })
            ->when($hari, fn ($q, $h) => $q->where('hari', $h))
            ->get();
    }

    /**
     * Periode yang boleh dipilih mahasiswa: periode aktif ditambah periode lain yang pernah punya kelas mahasiswa itu.
     * @return \Illuminate\Support\Collection<int, TahunAkademik>
     */
    public function periodeMahasiswa(Mahasiswa $mhs): Collection
    {
        return $this->gabungDenganAktif($mhs->periodeBerkelas());
    }

    /**
     * Periode yang boleh dipilih dosen: periode aktif ditambah periode lain yang punya jadwal resmi terbit miliknya.
     * @return \Illuminate\Support\Collection<int, TahunAkademik>
     */
    public function periodeDosen(Dosen $dosen): Collection
    {
        $id = Jadwal::query()->whereNull('simulasi_id')->where('status', 'published')
            ->where('dosen_id', $dosen->id)->distinct()->pluck('tahun_akademik_id');

        return $this->gabungDenganAktif(TahunAkademik::whereIn('id', $id)->orderByDesc('kode')->orderByDesc('periode')->get());
    }

    /** Pilih periode dari parameter ?periode=; nilai tak sah atau di luar pilihan kembali ke periode aktif. */
    public function pilihPeriode(Collection $pilihan, mixed $diminta): ?TahunAkademik
    {
        $aktif = TahunAkademik::aktif();
        $dipilih = $pilihan->firstWhere('id', (int) $diminta);

        return $dipilih ?? $aktif;
    }

    private function gabungDenganAktif(Collection $periode): Collection
    {
        $aktif = TahunAkademik::aktif();
        if ($aktif && ! $periode->contains('id', $aktif->id)) {
            $periode->push($aktif);
        }

        return $periode->sortByDesc(fn (TahunAkademik $t) => $t->kode . ($t->periode === 'genap' ? '2' : '1'))->values();
    }

    /** True bila mahasiswa belum punya agama yang dikenali sehingga MK Agama disembunyikan. */
    public function agamaPerluDiisi(Mahasiswa $mhs): bool
    {
        return ! in_array($mhs->agama, ['islam', 'protestan', 'katolik', 'hindu'], true);
    }

    /** @return array<int, Collection<int, Jadwal>> jadwal dikelompokkan menurut hari (1-6), hanya hari yang ada isinya */
    public function perHari(Collection $jadwal): array
    {
        return $jadwal->groupBy('hari')->sortKeys()->map(fn ($g) => $g->sortBy('jam_mulai')->values())->all();
    }

    public function hariIni(Collection $jadwal, CarbonInterface $sekarang): Collection
    {
        return $jadwal->where('hari', $sekarang->dayOfWeekIso)->sortBy('jam_mulai')->values();
    }

    /**
     * Sesi berikutnya yang belum mulai (hari ini setelah jam sekarang, atau hari-hari berikutnya).
     * Mengembalikan null bila tidak ada sesi sama sekali dalam seminggu.
     * @return array{jadwal:Jadwal,hari_ini:bool}|null
     */
    public function berikutnya(Collection $jadwal, CarbonInterface $sekarang): ?array
    {
        if ($jadwal->isEmpty()) {
            return null;
        }
        $hari = $sekarang->dayOfWeekIso;
        $jam = $sekarang->format('H:i:s');

        for ($selisih = 0; $selisih < 7; $selisih++) {
            $h = (($hari - 1 + $selisih) % 7) + 1;
            $kandidat = $jadwal->where('hari', $h)
                ->filter(fn (Jadwal $j) => $selisih > 0 || ConflictDetectionService::normal($j->jam_mulai) > $jam)
                ->sortBy('jam_mulai')->first();
            if ($kandidat) {
                return ['jadwal' => $kandidat, 'hari_ini' => $selisih === 0];
            }
        }

        // semua sesi pekan ini sudah lewat: sesi pertama pekan depan (hari yang sama dengan hari ini, sebelum jam sekarang)
        $pertama = $jadwal->sortBy(fn (Jadwal $j) => [$j->hari, $j->jam_mulai])->first();

        return ['jadwal' => $pertama, 'hari_ini' => false];
    }

    /** Ringkasan angka untuk kartu dashboard. */
    public function ringkasan(Collection $jadwal): array
    {
        return [
            'sesi'      => $jadwal->count(),
            'sks'       => (int) $jadwal->sum(fn (Jadwal $j) => $j->penugasan?->sks_efektif ?? $j->mataKuliah?->sks ?? 0),
            'hari'      => $jadwal->pluck('hari')->unique()->count(),
            'mk'        => $jadwal->pluck('mata_kuliah_id')->unique()->count(),
        ];
    }

    // ---------------------------------------------------------------- pengumuman

    /** @return Builder<Pengumuman> */
    private function pengumumanTerbit(): Builder
    {
        return Pengumuman::query()
            ->whereNotNull('dipublikasikan_pada')
            ->where('dipublikasikan_pada', '<=', now())
            ->latest('dipublikasikan_pada')->latest('id');
    }

    public function pengumumanDosen(): Builder
    {
        return $this->pengumumanTerbit()->whereIn('target', ['semua', 'dosen']);
    }

    public function pengumumanMahasiswa(Mahasiswa $mhs): Builder
    {
        $kelasIds = $mhs->idKelasDiizinkan();

        return $this->pengumumanTerbit()->where(function ($q) use ($kelasIds) {
            $q->whereIn('target', ['semua', 'mahasiswa'])
                ->orWhere(fn ($w) => $w->where('target', 'kelas')->whereIn('kelas_id', $kelasIds ?: [0]));
        });
    }
}
