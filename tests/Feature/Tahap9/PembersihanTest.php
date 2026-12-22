<?php

namespace Tests\Feature\Tahap9;

use App\Models\ActivityLog;
use App\Notifications\JadwalDiperbarui;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Tahap8\TahapDelapanTestCase;

class PembersihanTest extends TahapDelapanTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function berkas(string $path, int $jamLalu): void
    {
        Storage::disk('local')->put($path, 'isi');
        touch(Storage::disk('local')->path($path), time() - $jamLalu * 3600);
    }

    private function logLama(int $hariLalu, string $deskripsi): ActivityLog
    {
        $a = ActivityLog::create(['aksi' => 'ubah', 'deskripsi' => $deskripsi]);
        $a->forceFill(['created_at' => now()->subDays($hariLalu)])->save();

        return $a;
    }

    public function test_berkas_impor_yang_lama_dihapus_dan_yang_baru_dipertahankan(): void
    {
        $this->berkas('impor/lama.csv', 48);
        $this->berkas('impor/baru.csv', 1);
        $this->berkas('impor-mahasiswa/lama.json', 30);
        $this->berkas('impor-mahasiswa/baru.xlsx', 2);
        $this->berkas('lain/tetap.txt', 500);        // di luar folder impor: tidak boleh disentuh

        $this->artisan('sistem:bersihkan')->assertExitCode(0);

        $disk = Storage::disk('local');
        $this->assertFalse($disk->exists('impor/lama.csv'));
        $this->assertFalse($disk->exists('impor-mahasiswa/lama.json'));
        $this->assertTrue($disk->exists('impor/baru.csv'));
        $this->assertTrue($disk->exists('impor-mahasiswa/baru.xlsx'));
        $this->assertTrue($disk->exists('lain/tetap.txt'));
    }

    public function test_riwayat_aktivitas_lama_dihapus_dan_hasilnya_dicatat(): void
    {
        $this->logLama(400, 'Sangat Lama Uji');
        $this->logLama(10, 'Masih Baru Uji');

        $this->artisan('sistem:bersihkan')->assertExitCode(0);

        $this->assertSame(0, ActivityLog::where('deskripsi', 'Sangat Lama Uji')->count());
        $this->assertSame(1, ActivityLog::where('deskripsi', 'Masih Baru Uji')->count());
        $this->assertSame(1, ActivityLog::where('aksi', 'bersih')->count());
    }

    public function test_notifikasi_hanya_dihapus_bila_sudah_dibaca_dan_lama(): void
    {
        [, $u] = $this->mahasiswaAkun($this->kA);
        $buat = function (string $tanda) use ($u) {
            $u->notify(new JadwalDiperbarui('terbit', 1, [$tanda]));

            return DatabaseNotification::get()->first(fn ($n) => str_contains($n->data['pesan'], $tanda));
        };

        $buat('NOTIF-AAA')->forceFill(['read_at' => now()->subDays(200)])->save();      // dibaca lama: dihapus
        $buat('NOTIF-BBB')->forceFill(['read_at' => now()->subDays(5)])->save();        // dibaca baru: dipertahankan
        $buat('NOTIF-CCC')->forceFill(['created_at' => now()->subDays(300)])->save();   // belum dibaca: dipertahankan

        $this->artisan('sistem:bersihkan')->assertExitCode(0);

        $sisa = DatabaseNotification::get()->map(fn ($n) => $n->data['pesan'])->implode('|');
        $this->assertStringNotContainsString('NOTIF-AAA', $sisa);
        $this->assertStringContainsString('NOTIF-BBB', $sisa);
        $this->assertStringContainsString('NOTIF-CCC', $sisa);
    }

    public function test_opsi_mengubah_batas_waktu(): void
    {
        $this->logLama(30, 'Tiga Puluh Hari Uji');
        $this->berkas('impor/dua-jam.csv', 3);

        $this->artisan('sistem:bersihkan', ['--log-hari' => 10, '--impor-jam' => 2])->assertExitCode(0);

        $this->assertSame(0, ActivityLog::where('deskripsi', 'Tiga Puluh Hari Uji')->count());
        $this->assertFalse(Storage::disk('local')->exists('impor/dua-jam.csv'));
    }

    public function test_opsi_tidak_valid_ditolak_tanpa_menghapus_apa_pun(): void
    {
        $this->logLama(400, 'Harus Tetap Ada');

        $this->artisan('sistem:bersihkan', ['--log-hari' => 'abc'])->assertExitCode(1);
        $this->artisan('sistem:bersihkan', ['--impor-jam' => '0'])->assertExitCode(1);
        $this->artisan('sistem:bersihkan', ['--notifikasi-hari' => '-5'])->assertExitCode(1);

        $this->assertSame(1, ActivityLog::where('deskripsi', 'Harus Tetap Ada')->count());
    }

    public function test_pembersihan_terdaftar_pada_penjadwal(): void
    {
        $terdaftar = collect(app(Schedule::class)->events())->contains(fn ($e) => str_contains((string) $e->command, 'sistem:bersihkan'));

        $this->assertTrue($terdaftar);
    }
}
