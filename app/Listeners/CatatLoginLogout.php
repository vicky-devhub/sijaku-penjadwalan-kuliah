<?php

namespace App\Listeners;

use App\Models\ActivityLog;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Str;

/**
 * Mencatat login, logout, dan percobaan login gagal ke riwayat aktivitas.
 * Laravel menemukan listener ini otomatis (metode berawalan "handle" dengan tipe event).
 * Kata sandi tidak pernah dicatat; username dibersihkan dari karakter kontrol dan dipotong.
 */
class CatatLoginLogout
{
    public function handleLogin(Login $event): void
    {
        $this->catat($event->user?->getAuthIdentifier(), 'login', 'Masuk ke sistem sebagai ' . $this->nama($event->user));
    }

    public function handleLogout(Logout $event): void
    {
        if ($event->user) {
            $this->catat($event->user->getAuthIdentifier(), 'logout', 'Keluar dari sistem: ' . $this->nama($event->user));
        }
    }

    public function handleFailed(Failed $event): void
    {
        $username = Str::limit(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string) ($event->credentials['username'] ?? '')), 60, '...');

        $this->catat($event->user?->getAuthIdentifier(), 'login_gagal', "Percobaan masuk gagal untuk username \"$username\"");
    }

    private function nama(?object $user): string
    {
        return Str::limit((string) ($user->name ?? '-'), 80) . ' (' . ($user->username ?? '-') . ')';
    }

    private function catat(mixed $userId, string $aksi, string $deskripsi): void
    {
        ActivityLog::create([
            'user_id'    => $userId,
            'aksi'       => $aksi,
            'deskripsi'  => Str::limit($deskripsi, 250, ''),
            'ip_address' => request()?->ip(),
        ]);
    }
}
