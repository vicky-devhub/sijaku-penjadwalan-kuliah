<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\TokenResetSandi;
use App\Models\User;
use App\Notifications\ResetSandiNotifikasi;
use App\Notifications\SandiDiubahNotifikasi;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Reset kata sandi lewat email (Tahap 11).
 * - Pengguna memasukkan username (NIM/NIDN/username); tautan dikirim ke email akun (email akun, atau email dosen).
 * - Respons ke pengguna selalu sama, apakah akun ada atau tidak, agar daftar akun tidak dapat ditebak.
 * - Token acak disimpan sebagai hash, berlaku terbatas, sekali pakai, satu token aktif per akun.
 */
class ResetSandiService
{
    /** Alamat email tujuan: email akun, kalau kosong email pada data dosen. Null bila tidak ada yang sah. */
    public static function alamat(User $user): ?string
    {
        foreach ([$user->email, $user->dosen?->email] as $calon) {
            $calon = trim((string) $calon);
            if ($calon !== '' && filter_var($calon, FILTER_VALIDATE_EMAIL)) {
                return $calon;
            }
        }

        return null;
    }

    /** Kirim tautan reset bila akun ada, aktif, punya email, dan belum melewati batas permintaan. Tidak pernah melempar. */
    public function minta(string $username): void
    {
        $this->bersihkan();

        $user = User::with('dosen')->where('username', trim($username))->first();
        if (! $user || ! $user->is_aktif || ! ($alamat = self::alamat($user))) {
            return;
        }

        $kunci = 'reset-sandi:' . $user->id;
        if (RateLimiter::tooManyAttempts($kunci, (int) config('reset_sandi.maks_per_jam'))) {
            return;
        }
        RateLimiter::hit($kunci, 3600);

        $token = Str::random(64);
        DB::transaction(function () use ($user, $token) {
            TokenResetSandi::where('user_id', $user->id)->delete();
            TokenResetSandi::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $token)]);
        });

        try {
            Notification::route('mail', $alamat)->notify(new ResetSandiNotifikasi($user->name, $user->username, route('password.reset', $token), (int) config('reset_sandi.berlaku_menit')));
            ActivityLog::create(['user_id' => $user->id, 'aksi' => 'ubah', 'subjek_type' => $user->getMorphClass(), 'subjek_id' => $user->id, 'deskripsi' => "Meminta reset kata sandi akun {$user->username}", 'ip_address' => request()?->ip()]);
        } catch (\Throwable $e) {
            TokenResetSandi::where('user_id', $user->id)->delete();          // tautan tak terkirim: jangan biarkan token menggantung
            Log::error('Gagal mengirim email reset kata sandi: ' . $e->getMessage());
        }
    }

    /** Akun pemilik token bila token masih berlaku dan akunnya aktif. */
    public function pemilik(?string $token): ?User
    {
        if (blank($token)) {
            return null;
        }
        $baris = TokenResetSandi::where('token_hash', hash('sha256', $token))
            ->where('created_at', '>=', now()->subMinutes((int) config('reset_sandi.berlaku_menit')))->first();
        $user = $baris?->user;

        return $user && $user->is_aktif ? $user : null;
    }

    /** Pasang kata sandi baru. Token dihabiskan, sesi lama dan "ingat saya" dicabut. @return ?User null bila token tidak berlaku */
    public function setel(string $token, string $sandi): ?User
    {
        $user = $this->pemilik($token);
        if (! $user) {
            return null;
        }

        DB::transaction(function () use ($user, $sandi) {
            $user->forceFill(['password' => $sandi, 'wajib_ganti_sandi' => false, 'remember_token' => Str::random(60)])->save();
            TokenResetSandi::where('user_id', $user->id)->delete();
            if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
                DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
            }
            ActivityLog::create(['user_id' => $user->id, 'aksi' => 'ubah', 'subjek_type' => $user->getMorphClass(), 'subjek_id' => $user->id, 'deskripsi' => "Mengatur ulang kata sandi akun {$user->username} lewat email", 'ip_address' => request()?->ip()]);
        });

        if ($alamat = self::alamat($user)) {
            try {
                Notification::route('mail', $alamat)->notify(new SandiDiubahNotifikasi($user->name, $user->username));
            } catch (\Throwable $e) {
                Log::error('Gagal mengirim pemberitahuan kata sandi diubah: ' . $e->getMessage());
            }
        }

        return $user;
    }

    private function bersihkan(): void
    {
        TokenResetSandi::where('created_at', '<', now()->subMinutes((int) config('reset_sandi.berlaku_menit')))->delete();
    }
}
