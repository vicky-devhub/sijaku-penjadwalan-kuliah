<?php

namespace App\Services;

use App\Exceptions\JadwalTidakValidException;
use App\Models\ActivityLog;
use App\Models\Jadwal;
use App\Models\KonfigurasiPenjadwalan;
use App\Models\Penugasan;
use Illuminate\Support\Facades\DB;

/**
 * Penjadwalan manual: membuat, mengubah, menghapus, mengunci, dan mengubah status jadwal.
 * Semua pemeriksaan bentrok didelegasikan ke ConflictDetectionService.
 */
class JadwalManualService
{
    /** Status yang masih boleh diubah / dihapus. */
    public const BISA_DIUBAH = ['draft', 'under_review'];

    /** Perpindahan status yang diizinkan. */
    public const ALUR = [
        'draft'        => ['under_review'],
        'under_review' => ['approved', 'draft'],
        'approved'     => ['published', 'draft'],
        'published'    => ['draft', 'archived'],
        'revised'      => ['draft'],
        'archived'     => [],
    ];

    public function __construct(private ConflictDetectionService $deteksi)
    {
    }

    /**
     * Periksa tanpa menyimpan (dipakai pemeriksaan langsung di formulir).
     * @param array{penugasan_id:int,hari:int,jam_mulai:string,ruangan_id?:?int} $data
     * @return array{bentrok:array,peringatan:array,jam_selesai:string,durasi:int}
     */
    public function periksa(array $data, ?Jadwal $ada = null): array
    {
        [$penugasan, $kandidat, $durasi] = $this->siapkan($data);
        $hasil = $this->deteksi->periksa($kandidat, $ada?->id);

        if ($this->sudahTerjadwal($penugasan, $ada)) {
            array_unshift($hasil['bentrok'], ['jenis' => 'penugasan', 'pesan' => 'Penugasan ini sudah memiliki jadwal.', 'jadwal_id' => null]);
        }

        return $hasil + ['jam_selesai' => substr($kandidat['jam_selesai'], 0, 5), 'durasi' => $durasi];
    }

    public function simpan(array $data, ?Jadwal $ada = null, bool $abaikanPeringatan = false): Jadwal
    {
        if ($ada) {
            $this->pastikanBisaDiubah($ada);
        }

        [$penugasan, $kandidat] = $this->siapkan($data);
        $hasil = $this->periksa($data, $ada);

        if ($hasil['bentrok']) {
            throw new JadwalTidakValidException('Jadwal tidak dapat disimpan karena terdapat bentrok.', $hasil);
        }
        if ($hasil['peringatan'] && ! $abaikanPeringatan) {
            throw new JadwalTidakValidException('Ada peringatan yang perlu Anda konfirmasi sebelum menyimpan.', $hasil, true);
        }

        return DB::transaction(function () use ($ada, $penugasan, $kandidat, $data) {
            $isi = [
                'dosen_id'    => $penugasan->dosen_id,
                'ruangan_id'  => $kandidat['ruangan_id'],
                'hari'        => $kandidat['hari'],
                'jam_mulai'   => $kandidat['jam_mulai'],
                'jam_selesai' => $kandidat['jam_selesai'],
                'catatan'     => $data['catatan'] ?? null,
            ];

            if ($ada) {
                $lama = $ada->only(['hari', 'jam_mulai', 'jam_selesai', 'ruangan_id', 'dosen_id']);
                $ada->update($isi + ['versi' => $ada->versi + 1]);
                $ada->kelas()->sync($penugasan->kelas->pluck('id')->all());
                ActivityLog::catat('ubah', $ada, 'Mengubah jadwal ' . $this->ringkas($ada), $lama, $ada->only(array_keys($lama)));

                return $ada;
            }

            $jadwal = Jadwal::create($isi + [
                'tahun_akademik_id' => $penugasan->tahun_akademik_id,
                'penugasan_id'      => $penugasan->id,
                'mata_kuliah_id'    => $penugasan->mata_kuliah_id,
                'status'            => 'draft',
                'sumber'            => 'manual',
                'versi'             => 1,
                'dibuat_oleh'       => auth()->id(),
            ]);
            $jadwal->kelas()->sync($penugasan->kelas->pluck('id')->all());
            ActivityLog::catat('tambah', $jadwal, 'Menjadwalkan ' . $this->ringkas($jadwal));

            return $jadwal;
        });
    }

    public function hapus(Jadwal $jadwal): void
    {
        $this->pastikanBisaDiubah($jadwal);

        $ringkas = $this->ringkas($jadwal);
        $jadwal->delete();   // jadwal_kelas ikut terhapus (cascade)
        ActivityLog::catat('hapus', null, "Menghapus jadwal $ringkas");
    }

    public function kunci(Jadwal $jadwal, bool $kunci): Jadwal
    {
        $jadwal->update(['is_terkunci' => $kunci]);
        ActivityLog::catat('ubah', $jadwal, ($kunci ? 'Mengunci' : 'Membuka kunci') . ' jadwal ' . $this->ringkas($jadwal));

        return $jadwal;
    }

    /**
     * Persetujuan (menjadi Approved) hanya lewat PengajuanService ($lewatPengajuan = true).
     * Jadwal yang sedang diajukan tidak dapat diubah statusnya satu per satu.
     */
    public function ubahStatus(Jadwal $jadwal, string $baru, bool $lewatPengajuan = false): Jadwal
    {
        if (! $lewatPengajuan) {
            if ($jadwal->pengajuan_id) {
                throw JadwalTidakValidException::dariPesan('Jadwal ini sedang diajukan untuk persetujuan. Batalkan pengajuan semesternya terlebih dahulu.');
            }
            if ($baru === 'approved') {
                throw JadwalTidakValidException::dariPesan('Persetujuan jadwal dilakukan oleh Ketua Program Studi melalui pengajuan per semester.');
            }
        }

        if (! in_array($baru, self::ALUR[$jadwal->status] ?? [], true)) {
            throw JadwalTidakValidException::dariPesan(
                "Status {$jadwal->label_status} tidak dapat langsung menjadi " . (Jadwal::STATUS[$baru] ?? $baru) . '.'
            );
        }

        // Jadwal yang disetujui atau dipublikasikan harus bersih dari bentrok
        if (in_array($baru, ['approved', 'published'], true)) {
            $hasil = $this->deteksi->periksa($this->kandidatDari($jadwal), $jadwal->id);
            if ($hasil['bentrok']) {
                throw new JadwalTidakValidException('Tidak dapat dilanjutkan: jadwal ini masih bentrok.', $hasil);
            }
        }

        $lama = $jadwal->status;
        $jadwal->update(['status' => $baru] + ($lama === 'published' && $baru === 'draft' ? ['versi' => $jadwal->versi + 1] : []));
        ActivityLog::catat('ubah', $jadwal, 'Status jadwal ' . $this->ringkas($jadwal) . " dari $lama menjadi $baru", ['status' => $lama], ['status' => $baru]);

        return $jadwal;
    }

    /** Teks pilihan penugasan: "Struktur Data (3 SKS) - Dosen - 1A, 1B". Relasi harus sudah dimuat. */
    public static function labelPenugasan(Penugasan $p): string
    {
        return ($p->mataKuliah?->nama ?? '?') . ' (' . $p->sks_efektif . ' SKS) - '
            . ($p->dosen?->nama_lengkap ?? 'tanpa dosen') . ' - '
            . ($p->label ?: $p->kelas->pluck('kode')->implode(', '));
    }

    // ---- internal ----

    /** @return array{0:Penugasan,1:array,2:int} */
    private function siapkan(array $data): array
    {
        $p = Penugasan::with(['mataKuliah', 'dosen', 'kelas'])->findOrFail($data['penugasan_id']);
        $durasi  = $p->sks_efektif * (int) KonfigurasiPenjadwalan::nilai('menit_per_sks', 50);
        $mulai   = ConflictDetectionService::normal($data['jam_mulai']);

        return [$p, [
            'tahun_akademik_id' => $p->tahun_akademik_id,
            'simulasi_id'       => null,
            'mata_kuliah_id'    => $p->mata_kuliah_id,
            'dosen_id'          => $p->dosen_id,
            'ruangan_id'        => $data['ruangan_id'] ?? null,
            'hari'              => (int) $data['hari'],
            'jam_mulai'         => $mulai,
            'jam_selesai'       => ConflictDetectionService::tambahMenit($mulai, $durasi),
            'kelas_ids'         => $p->kelas->pluck('id')->all(),
        ], $durasi];
    }

    private function kandidatDari(Jadwal $j): array
    {
        return [
            'tahun_akademik_id' => $j->tahun_akademik_id,
            'simulasi_id'       => $j->simulasi_id,
            'mata_kuliah_id'    => $j->mata_kuliah_id,
            'dosen_id'          => $j->dosen_id,
            'ruangan_id'        => $j->ruangan_id,
            'hari'              => $j->hari,
            'jam_mulai'         => $j->jam_mulai,
            'jam_selesai'       => $j->jam_selesai,
            'kelas_ids'         => $j->kelas()->pluck('kelas.id')->all(),
        ];
    }

    private function sudahTerjadwal(Penugasan $p, ?Jadwal $kecuali): bool
    {
        return Jadwal::resmi()->where('penugasan_id', $p->id)
            ->whereNotIn('status', ConflictDetectionService::STATUS_DIABAIKAN)
            ->when($kecuali, fn ($q, $j) => $q->where('id', '!=', $j->id))
            ->exists();
    }

    private function pastikanBisaDiubah(Jadwal $j): void
    {
        if ($j->is_terkunci) {
            throw JadwalTidakValidException::dariPesan('Jadwal ini terkunci. Buka kunci terlebih dahulu.');
        }
        if ($j->pengajuan_id) {
            throw JadwalTidakValidException::dariPesan('Jadwal ini sedang diajukan untuk persetujuan, sehingga tidak dapat diubah atau dihapus.');
        }
        if (! in_array($j->status, self::BISA_DIUBAH, true)) {
            throw JadwalTidakValidException::dariPesan("Jadwal berstatus {$j->label_status} tidak dapat diubah atau dihapus. Kembalikan ke Draft terlebih dahulu.");
        }
    }

    private function ringkas(Jadwal $j): string
    {
        $j->loadMissing(['mataKuliah', 'kelas']);

        return ConflictDetectionService::deskripsi($j);
    }
}
