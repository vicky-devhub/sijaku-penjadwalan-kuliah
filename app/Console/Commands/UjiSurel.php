<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** Uji pengaturan SMTP di .env: php artisan surel:uji alamat@contoh.ac.id */
class UjiSurel extends Command
{
    protected $signature = 'surel:uji {alamat : Alamat email penerima uji}';
    protected $description = 'Kirim email percobaan untuk memeriksa pengaturan SMTP (.env).';

    public function handle(): int
    {
        $alamat = $this->argument('alamat');
        if (! filter_var($alamat, FILTER_VALIDATE_EMAIL)) {
            $this->error('Alamat email tidak sah.');

            return self::FAILURE;
        }

        $this->line('Pengirim: ' . config('mail.from.address') . ' | driver: ' . config('mail.default'));
        if (config('mail.default') === 'log') {
            $this->warn('MAIL_MAILER=log: email hanya ditulis ke storage/logs, tidak dikirim sungguhan.');
        }

        try {
            Mail::raw('Email percobaan dari ' . config('app.name') . '. Jika Anda menerima ini, pengaturan SMTP sudah benar.', fn ($m) => $m->to($alamat)->subject('Uji SMTP ' . config('app.name')));
        } catch (\Throwable $e) {
            $this->error('Gagal mengirim: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Email percobaan dikirim ke $alamat.");

        return self::SUCCESS;
    }
}
