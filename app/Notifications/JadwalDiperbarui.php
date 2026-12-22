<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Ringkasan perubahan jadwal untuk satu penerima (satu notifikasi per orang, bukan per jadwal).
 * $jenis: 'terbit' (jadwal dipublikasikan) atau 'cabut' (publikasi dicabut / jadwal diarsipkan).
 */
class JadwalDiperbarui extends Notification
{
    /** @param  string[]  $contoh  beberapa jadwal pertama, sudah berupa teks */
    public function __construct(private string $jenis, private int $jumlah, private array $contoh)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $sisa = $this->jumlah - count($this->contoh);

        return [
            'jenis'  => 'jadwal',
            'judul'  => $this->jenis === 'terbit' ? 'Jadwal kuliah diterbitkan' : 'Publikasi jadwal dicabut',
            'pesan'  => $this->jumlah . ' jadwal: ' . implode('; ', $this->contoh) . ($sisa > 0 ? " dan $sisa lainnya" : '') . '.',
            'tujuan' => 'jadwal',
        ];
    }
}
