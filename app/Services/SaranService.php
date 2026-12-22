<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Saran;
use App\Models\SaranBalasan;
use App\Models\User;
use App\Notifications\SaranNotifikasi;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** Alur saran: pimpinan mengirim, penerima (lihat config/saran.php) membaca, membalas, dan menandai tindak lanjut. */
class SaranService
{
    /**
     * Penerima saran: tujuan 'admin' = pengguna aktif berperan di config('saran.penerima');
     * tujuan lain = akun pimpinan aktif dengan jabatan tersebut.
     *
     * @return Collection<int,User>
     */
    public function penerima(string $tujuan = Saran::TUJUAN_ADMIN): Collection
    {
        $dasar = User::where('is_aktif', true);

        if ($tujuan === Saran::TUJUAN_ADMIN) {
            return $dasar->whereHas('role', fn ($q) => $q->whereIn('nama', config('saran.penerima', ['admin'])))->get();
        }

        return $dasar->whereHas('role', fn ($q) => $q->where('nama', 'pimpinan'))
            ->whereRaw('lower(trim(jabatan)) = ?', [mb_strtolower(trim($tujuan))])->get();
    }

    /** @param array{judul:string,kategori:string,isi:string,tujuan?:?string,dosen_id?:?int,mata_kuliah_id?:?int} $data */
    public function kirim(User $pengirim, array $data): Saran
    {
        $saran = Saran::create([
            'user_id' => $pengirim->id, 'nama_pengirim' => $pengirim->name, 'jabatan_pengirim' => $pengirim->jabatan,
            'judul' => $data['judul'], 'kategori' => $data['kategori'], 'isi' => $data['isi'], 'tujuan' => $data['tujuan'] ?? Saran::TUJUAN_ADMIN,
            'dosen_id' => $data['dosen_id'] ?? null, 'mata_kuliah_id' => $data['mata_kuliah_id'] ?? null, 'status' => 'baru',
        ]);

        ActivityLog::catat('tambah', $saran, "Mengirim saran kepada {$saran->label_tujuan}: {$saran->judul}");
        $penerima = $this->penerima($saran->tujuan);
        if ($penerima->isNotEmpty()) {
            Notification::send($penerima, new SaranNotifikasi($saran, 'baru'));
        }

        return $saran;
    }

    /** Penerima membuka saran: status baru otomatis menjadi dibaca. */
    public function tandaiDibaca(Saran $saran): void
    {
        if ($saran->status === 'baru') {
            $saran->update(['status' => 'dibaca']);
        }
    }

    public function balas(Saran $saran, User $pembalas, string $isi): SaranBalasan
    {
        $balasan = $saran->balasan()->create(['user_id' => $pembalas->id, 'nama' => $pembalas->name, 'isi' => $isi]);
        $this->tandaiDibaca($saran);
        ActivityLog::catat('tambah', $saran, "Membalas saran: {$saran->judul}");
        $this->beriTahuPengirim($saran, 'dibalas', $isi);

        return $balasan;
    }

    public function ubahStatus(Saran $saran, string $status): void
    {
        $lama = $saran->status;
        if ($lama === $status) {
            return;
        }
        $saran->update(['status' => $status]);
        ActivityLog::catat('ubah', $saran, "Mengubah status saran \"{$saran->judul}\" menjadi {$status}", ['status' => $lama], ['status' => $status]);

        if ($status === 'ditindaklanjuti') {
            $this->beriTahuPengirim($saran, 'ditindaklanjuti');
        }
    }

    private function beriTahuPengirim(Saran $saran, string $peristiwa, ?string $isi = null): void
    {
        $pengirim = $saran->pengirim;
        if ($pengirim && $pengirim->is_aktif) {
            $pengirim->notify(new SaranNotifikasi($saran, $peristiwa, $isi));
        }
    }
}
