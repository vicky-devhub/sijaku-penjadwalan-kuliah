<?php

namespace App\Notifications;

use App\Models\PengajuanJadwal;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/**
 * Pemberitahuan persetujuan jadwal: 'diajukan' dan 'dibatalkan' (ke Ketua Program Studi), 'disetujui' dan 'ditolak' (ke admin).
 * Disimpan di database.
 */
class PengajuanNotifikasi extends Notification
{
    public function __construct(private PengajuanJadwal $pengajuan, private string $peristiwa)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $p = $this->pengajuan;
        $smt = "semester {$p->semester}";

        [$judul, $pesan] = match ($this->peristiwa) {
            'diajukan'   => ["Pengajuan jadwal $smt menunggu persetujuan Anda", "{$p->jumlah_jadwal} jadwal diajukan oleh " . ($p->nama_pengaju ?? 'admin') . ($p->catatan_pengaju ? ". Catatan: {$p->catatan_pengaju}" : '.')],
            'disetujui'  => ["Jadwal $smt disetujui", ($p->nama_pemutus ?? 'Ketua Program Studi') . ' menyetujui pengajuan. Jadwal siap dipublikasikan.' . ($p->catatan_putusan ? " Catatan: {$p->catatan_putusan}" : '')],
            'ditolak'    => ["Pengajuan jadwal $smt ditolak", 'Alasan: ' . ($p->catatan_putusan ?? '-')],
            'dibatalkan' => ["Pengajuan jadwal $smt dibatalkan admin", 'Pengajuan ditarik kembali sebelum diputuskan.'],
            default      => ["Pengajuan jadwal $smt", ''],
        };

        return [
            'jenis'        => 'pengajuan',
            'pengajuan_id' => $p->id,
            'peristiwa'    => $this->peristiwa,
            'judul'        => $judul,
            'pesan'        => Str::limit(preg_replace('/\s+/', ' ', $pesan), 160),
            'tujuan'       => 'pengajuan',
        ];
    }
}
