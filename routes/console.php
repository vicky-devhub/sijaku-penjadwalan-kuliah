<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tahap 9: pembersihan harian. Di server, scheduler Laravel harus dipicu cron setiap menit (lihat docs/KEAMANAN_DAN_DEPLOY.md).
Schedule::command('sistem:bersihkan')->dailyAt('02:30');
