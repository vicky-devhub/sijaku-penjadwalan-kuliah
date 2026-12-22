<?php

namespace App\Notifications;

use App\Models\Saran;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Pemberitahuan terkait saran: 'baru' (ke penerima), 'dibalas' dan 'ditindaklanjuti' (ke pengirim). Disimpan di database. */
class SaranNotifikasi extends Notification
{
    public function __construct(private Saran $saran, private string $peristiwa, private ?string $isi = null)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $judul = Str::limit($this->saran->judul, 100);

        return [
            'jenis'    => 'saran',
            'saran_id' => $this->saran->id,
            'peristiwa' => $this->peristiwa,
            'judul'    => match ($this->peristiwa) {
                'baru'            => "Saran baru dari {$this->saran->nama_pengirim}: $judul",
                'dibalas'         => "Saran Anda dibalas: $judul",
                'ditindaklanjuti' => "Saran Anda ditindaklanjuti: $judul",
                default           => "Saran: $judul",
            },
            'pesan'    => Str::limit(preg_replace('/\s+/', ' ', $this->isi ?? $this->saran->isi), 160),
            'tujuan'   => 'saran',
        ];
    }
}
