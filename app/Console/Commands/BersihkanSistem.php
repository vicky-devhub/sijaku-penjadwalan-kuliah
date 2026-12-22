<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Services\PengaturanService;
use Illuminate\Console\Command;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;

/** Membuang data usang: berkas impor yang tidak dikonfirmasi, riwayat aktivitas lama, dan notifikasi lama yang sudah dibaca. */
class BersihkanSistem extends Command
{
    protected $signature = 'sistem:bersihkan
        {--log-hari= : Hapus riwayat aktivitas yang lebih lama dari sekian hari (bawaan: Pengaturan, 365)}
        {--notifikasi-hari= : Hapus notifikasi yang SUDAH dibaca lebih dari sekian hari (bawaan: Pengaturan, 90)}
        {--impor-jam= : Hapus berkas impor yang tidak dikonfirmasi setelah sekian jam (bawaan: Pengaturan, 24)}';

    protected $description = 'Bersihkan berkas impor sisa, riwayat aktivitas lama, dan notifikasi lama';

    public function handle(): int
    {
        // Opsi yang tidak diberikan memakai nilai dari halaman Pengaturan.
        $bawaan = ['log-hari' => 'retensi_log_hari', 'notifikasi-hari' => 'retensi_notifikasi_hari', 'impor-jam' => 'retensi_impor_jam'];
        $nilai = [];
        foreach ($bawaan as $opsi => $kunci) {
            $diberikan = $this->option($opsi);
            $teks = ($diberikan === null || $diberikan === '') ? PengaturanService::nilai($kunci) : (string) $diberikan;
            if (! ctype_digit($teks) || (int) $teks < 1) {
                $this->error("Opsi --$opsi harus bilangan bulat positif.");

                return self::FAILURE;
            }
            $nilai[$opsi] = (int) $teks;
        }
        [$hariLog, $hariNotif, $jamImpor] = [$nilai['log-hari'], $nilai['notifikasi-hari'], $nilai['impor-jam']];

        $disk = Storage::disk('local');
        $batas = now()->subHours($jamImpor)->getTimestamp();
        $berkas = 0;
        foreach (['impor', 'impor-mahasiswa', 'impor-dosen'] as $folder) {
            foreach ($disk->files($folder) as $f) {
                if ($disk->lastModified($f) < $batas) {
                    $disk->delete($f);
                    $berkas++;
                }
            }
        }

        $log = ActivityLog::where('created_at', '<', now()->subDays($hariLog))->delete();
        $notif = DatabaseNotification::whereNotNull('read_at')->where('read_at', '<', now()->subDays($hariNotif))->delete();

        $ringkas = "Pembersihan: $berkas berkas impor, $log riwayat aktivitas, $notif notifikasi dihapus.";
        ActivityLog::catat('bersih', null, $ringkas);
        $this->info($ringkas);

        return self::SUCCESS;
    }
}
