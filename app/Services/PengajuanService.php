<?php

namespace App\Services;

use App\Exceptions\JadwalTidakValidException;
use App\Models\ActivityLog;
use App\Models\Jadwal;
use App\Models\PengajuanJadwal;
use App\Models\User;
use App\Notifications\PengajuanNotifikasi;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Persetujuan jadwal per semester: admin mengajukan, Ketua Program Studi menyetujui atau menolak.
 * Semua perubahan status jadwal tetap lewat JadwalManualService::ubahStatus (aturan alur dan pemeriksaan bentrok sama).
 */
class PengajuanService
{
    public function __construct(private JadwalManualService $manual, private PublikasiService $publikasi, private ConflictDetectionService $deteksi)
    {
    }

    /** Jadwal semester yang dapat diajukan: Draft atau Under Review yang belum terikat pengajuan. */
    public function dapatDiajukan(int $taId, int $semester)
    {
        return $this->publikasi->lingkup($taId, $semester)->whereIn('status', ['draft', 'under_review'])->whereNull('pengajuan_id');
    }

    public function ajukan(int $taId, int $semester, ?User $pengaju, ?string $catatan = null): PengajuanJadwal
    {
        if (PengajuanJadwal::menunggu()->where('tahun_akademik_id', $taId)->where('semester', $semester)->exists()) {
            throw JadwalTidakValidException::dariPesan("Semester $semester sudah memiliki pengajuan yang menunggu keputusan.");
        }

        $daftar = $this->dapatDiajukan($taId, $semester)->with(['mataKuliah', 'kelas'])->orderBy('id')->get();
        if ($daftar->isEmpty()) {
            throw JadwalTidakValidException::dariPesan("Tidak ada jadwal Draft atau Under Review pada semester $semester yang dapat diajukan.");
        }

        // Semester yang masih bentrok tidak diajukan: perbaiki dahulu agar Ketua Program Studi menerima jadwal yang bersih.
        $idDiajukan = $daftar->pluck('id')->all();
        $bentrok = collect($this->deteksi->pindaiSemua($taId))->filter(fn ($b) => in_array($b['a']->id, $idDiajukan, true) || in_array($b['b']->id, $idDiajukan, true));
        if ($bentrok->isNotEmpty()) {
            $contoh = $bentrok->take(3)->map(fn ($b) => $b['pesan'] ?? 'bentrok')->implode(' ');
            throw JadwalTidakValidException::dariPesan("Pengajuan semester $semester ditolak sistem: masih ada {$bentrok->count()} bentrok. " . $contoh);
        }

        $pengajuan = DB::transaction(function () use ($taId, $semester, $pengaju, $catatan, $daftar) {
            $daftar->loadMissing(['dosen', 'ruangan']);
            $pengajuan = PengajuanJadwal::create([
                'rincian' => $this->rincian($daftar),
                'tahun_akademik_id' => $taId, 'semester' => $semester, 'status' => 'menunggu',
                'diajukan_oleh' => $pengaju?->id, 'nama_pengaju' => $pengaju?->name, 'catatan_pengaju' => $catatan ?: null,
                'jumlah_jadwal' => $daftar->count(),
            ]);

            foreach ($daftar as $j) {
                if ($j->status === 'draft') {
                    $this->manual->ubahStatus($j, 'under_review', true);
                }
            }
            Jadwal::whereIn('id', $daftar->pluck('id'))->update(['pengajuan_id' => $pengajuan->id]);

            ActivityLog::catat('ajukan', null, "Mengajukan persetujuan jadwal semester $semester ({$daftar->count()} jadwal).");

            return $pengajuan;
        });

        $this->beritahu($this->penyetuju(), $pengajuan, 'diajukan');

        return $pengajuan;
    }

    /** @throws AuthorizationException bila bukan Ketua Program Studi */
    public function setujui(PengajuanJadwal $pengajuan, User $pemutus, ?string $catatan = null): PengajuanJadwal
    {
        $this->pastikanBerhak($pemutus);
        $this->pastikanMenunggu($pengajuan);

        $hasil = DB::transaction(function () use ($pengajuan, $pemutus, $catatan) {
            foreach ($pengajuan->jadwal()->where('status', 'under_review')->with(['mataKuliah', 'kelas'])->orderBy('id')->get() as $j) {
                try {
                    $this->manual->ubahStatus($j, 'approved', true);
                } catch (JadwalTidakValidException $e) {
                    // seluruh persetujuan dibatalkan: pengajuan tetap menunggu dan tidak ada jadwal yang berubah
                    throw JadwalTidakValidException::dariPesan('Persetujuan dibatalkan: ' . ConflictDetectionService::deskripsi($j) . ' - ' . $e->getMessage());
                }
            }

            return $this->putuskan($pengajuan, $pemutus, 'disetujui', $catatan, 'Menyetujui');
        });
        $this->beritahu($this->admin(), $hasil, 'disetujui');

        return $hasil;
    }

    /** Catatan wajib diisi bila menolak. */
    public function tolak(PengajuanJadwal $pengajuan, User $pemutus, ?string $catatan): PengajuanJadwal
    {
        $this->pastikanBerhak($pemutus);
        $this->pastikanMenunggu($pengajuan);
        if (trim((string) $catatan) === '') {
            throw JadwalTidakValidException::dariPesan('Alasan penolakan wajib diisi.');
        }

        $hasil = DB::transaction(function () use ($pengajuan, $pemutus, $catatan) {
            $this->kembalikanKeDraft($pengajuan);

            return $this->putuskan($pengajuan, $pemutus, 'ditolak', $catatan, 'Menolak');
        });
        $this->beritahu($this->admin(), $hasil, 'ditolak');

        return $hasil;
    }

    /** Admin menarik kembali pengajuan yang belum diputuskan. */
    public function batalkan(PengajuanJadwal $pengajuan, ?User $oleh = null): PengajuanJadwal
    {
        $this->pastikanMenunggu($pengajuan);

        $hasil = DB::transaction(function () use ($pengajuan, $oleh) {
            $this->kembalikanKeDraft($pengajuan);
            $pengajuan->update(['status' => 'dibatalkan', 'diputuskan_pada' => now()]);
            ActivityLog::catat('ajukan', null, "Membatalkan pengajuan jadwal semester {$pengajuan->semester}.");

            return $pengajuan;
        });
        $this->beritahu($this->penyetuju(), $hasil, 'dibatalkan');

        return $hasil;
    }

    /** Ketua Program Studi (pimpinan aktif berjabatan penyetuju). @return Collection<int,User> */
    public function penyetuju(): Collection
    {
        $jabatan = array_map(fn ($j) => mb_strtolower(trim($j)), config('persetujuan.jabatan_penyetuju', []));

        return User::where('is_aktif', true)->whereHas('role', fn ($q) => $q->where('nama', 'pimpinan'))
            ->get()->filter(fn (User $u) => in_array(mb_strtolower(trim((string) $u->jabatan)), $jabatan, true))->values();
    }

    /** @return Collection<int,User> */
    public function admin(): Collection
    {
        return User::where('is_aktif', true)->whereHas('role', fn ($q) => $q->where('nama', 'admin'))->get();
    }

    // ---- internal ----

    private function beritahu(Collection $penerima, PengajuanJadwal $pengajuan, string $peristiwa): void
    {
        if ($penerima->isNotEmpty()) {
            Notification::send($penerima, new PengajuanNotifikasi($pengajuan->fresh(), $peristiwa));
        }
    }

    /** Salinan jadwal yang diajukan, tersusun menurut hari lalu jam. */
    private function rincian($daftar): array
    {
        return $daftar->sortBy([['hari', 'asc'], ['jam_mulai', 'asc']])->map(fn (Jadwal $j) => [
            'hari'    => $j->nama_hari,
            'jam'     => substr($j->jam_mulai, 0, 5) . '-' . substr($j->jam_selesai, 0, 5),
            'mk'      => $j->mataKuliah->nama,
            'kelas'   => $j->kelas->sortBy('kode')->pluck('kode')->implode(', '),
            'dosen'   => $j->dosen?->nama_lengkap ?? '-',
            'ruangan' => $j->ruangan?->kode ?? '-',
        ])->values()->all();
    }

    private function pastikanBerhak(User $u): void
    {
        if (! $u->bolehMenyetujuiJadwal()) {
            throw new AuthorizationException('Hanya Ketua Program Studi yang dapat memutuskan pengajuan jadwal.');
        }
    }

    private function pastikanMenunggu(PengajuanJadwal $p): void
    {
        if ($p->fresh()?->status !== 'menunggu') {
            throw JadwalTidakValidException::dariPesan('Pengajuan ini sudah diputuskan atau dibatalkan.');
        }
    }

    private function kembalikanKeDraft(PengajuanJadwal $pengajuan): void
    {
        foreach ($pengajuan->jadwal()->where('status', 'under_review')->get() as $j) {
            $this->manual->ubahStatus($j, 'draft', true);
        }
        $pengajuan->jadwal()->update(['pengajuan_id' => null]);
    }

    private function putuskan(PengajuanJadwal $pengajuan, User $pemutus, string $status, ?string $catatan, string $kata): PengajuanJadwal
    {
        $pengajuan->jadwal()->update(['pengajuan_id' => null]);
        $pengajuan->update([
            'status' => $status, 'diputuskan_oleh' => $pemutus->id, 'nama_pemutus' => $pemutus->name, 'jabatan_pemutus' => $pemutus->jabatan,
            'catatan_putusan' => $catatan ? trim($catatan) : null, 'diputuskan_pada' => now(),
        ]);
        ActivityLog::catat('setujui', null, "$kata pengajuan jadwal semester {$pengajuan->semester} ({$pengajuan->jumlah_jadwal} jadwal).");

        return $pengajuan;
    }
}
