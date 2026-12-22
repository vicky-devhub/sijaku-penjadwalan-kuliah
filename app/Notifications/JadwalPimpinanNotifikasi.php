<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Pemberitahuan untuk pimpinan (10G): jadwal diterbitkan atau publikasinya dicabut.
 * Satu notifikasi per peristiwa, berisi jumlah jadwal dan semester yang terkena, bukan daftar jadwal.
 * $jenis: 'terbit' atau 'cabut'.
 */
class JadwalPimpinanNotifikasi extends Notification
{
    /** @param  int[]  $semester  angka semester yang terkena, sudah unik dan terurut */
    public function __construct(private string $jenis, private int $jumlah, private array $semester, private string $periode, private int $milikSaya = 0)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $smt = $this->semester ? 'semester ' . implode(', ', $this->semester) : 'beberapa semester';
        $terbit = $this->jenis === 'terbit';

        return [
            'jenis'     => 'jadwal',
            'peristiwa' => $this->jenis,
            'judul'     => $terbit ? "Jadwal $smt dipublikasikan" : "Publikasi jadwal $smt dicabut",
            'pesan'     => "{$this->jumlah} jadwal {$this->periode} " . ($terbit ? 'kini resmi dan dapat dilihat dosen serta mahasiswa.' : 'ditarik dari publikasi dan kembali menjadi draf.')
                . ($this->milikSaya > 0 ? " {$this->milikSaya} di antaranya adalah jadwal mengajar Anda." : ''),
            'tujuan'    => 'jadwal_pimpinan',
        ];
    }
}
