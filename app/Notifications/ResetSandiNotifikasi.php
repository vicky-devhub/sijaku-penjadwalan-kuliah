<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Email berisi tautan reset kata sandi (Tahap 11). Dikirim ke alamat email akun lewat Notification::route('mail', ...). */
class ResetSandiNotifikasi extends Notification
{
    public function __construct(private string $nama, private string $username, public readonly string $url, private int $menit)
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->from((string) config('mail.from.address'), \App\Services\PengaturanService::nilai('nama_aplikasi'))
            ->subject('Atur ulang kata sandi akun Anda')
            ->greeting("Halo, {$this->nama}")
            ->line("Kami menerima permintaan mengatur ulang kata sandi untuk akun {$this->username}.")
            ->action('Atur ulang kata sandi', $this->url)
            ->line("Tautan ini berlaku {$this->menit} menit dan hanya dapat dipakai satu kali.")
            ->line('Jika Anda tidak meminta ini, abaikan email ini. Kata sandi Anda tidak berubah.');
    }
}
