<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Pemberitahuan keamanan: kata sandi akun baru saja diubah lewat reset. */
class SandiDiubahNotifikasi extends Notification
{
    public function __construct(private string $nama, private string $username)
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
            ->subject('Kata sandi akun Anda telah diubah')
            ->greeting("Halo, {$this->nama}")
            ->line("Kata sandi akun {$this->username} baru saja diubah melalui fitur lupa password.")
            ->line('Jika ini bukan Anda, segera hubungi administrator program studi.');
    }
}
