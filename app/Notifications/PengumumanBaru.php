<?php

namespace App\Notifications;

use App\Models\Pengumuman;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Pemberitahuan pengumuman baru (disimpan di database; tampil pada lonceng dan halaman Notifikasi). */
class PengumumanBaru extends Notification
{
    public function __construct(private Pengumuman $pengumuman)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'jenis'  => 'pengumuman',
            'pengumuman_id' => $this->pengumuman->id,
            'judul'  => 'Pengumuman baru: ' . Str::limit($this->pengumuman->judul, 120),
            'pesan'  => Str::limit(preg_replace('/\s+/', ' ', $this->pengumuman->isi), 160),
            'tujuan' => 'pengumuman',
        ];
    }
}
