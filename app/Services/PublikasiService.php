<?php

namespace App\Services;

use App\Exceptions\JadwalTidakValidException;
use App\Models\ActivityLog;
use App\Models\Jadwal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as KoleksiEloquent;

/**
 * Publikasi dan pencabutan jadwal secara massal. Persetujuan tidak lagi dilakukan di sini (lihat PengajuanService).
 * Perubahan status jadwal secara massal (per semester atau per kelas).
 * Setiap jadwal tetap melewati JadwalManualService::ubahStatus, sehingga aturan alur dan
 * pemeriksaan bentrok sama persis dengan perubahan satu per satu. Jadwal yang gagal dilaporkan, tidak dipaksa.
 */
class PublikasiService
{
    /** aksi => label */
    public const AKSI = ['terbitkan' => 'Publikasikan', 'cabut' => 'Cabut publikasi'];

    public function __construct(private JadwalManualService $manual, private NotifikasiService $notifikasi)
    {
    }

    public function lingkup(int $taId, ?int $semester = null, ?int $kelasId = null): Builder
    {
        return Jadwal::resmi()->where('tahun_akademik_id', $taId)
            ->when($semester, fn ($q, $v) => $q->whereHas('kelas.semester', fn ($w) => $w->where('angka', $v)))
            ->when($kelasId, fn ($q, $v) => $q->whereHas('kelas', fn ($w) => $w->where('kelas.id', $v)));
    }

    /** @return array<string,int> status => jumlah */
    public function hitung(int $taId, ?int $semester = null, ?int $kelasId = null): array
    {
        return $this->lingkup($taId, $semester, $kelasId)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();
    }

    /** @return array{berhasil:int,total:int,gagal:array<int,array{jadwal:string,pesan:string}>} */
    public function proses(string $aksi, int $taId, ?int $semester = null, ?int $kelasId = null): array
    {
        if (! isset(self::AKSI[$aksi])) {
            throw new \InvalidArgumentException("Aksi tidak dikenal: $aksi");
        }
        [$asal, $langkah] = $this->rencana($aksi);

        $daftar = $this->lingkup($taId, $semester, $kelasId)->whereIn('status', $asal)
            ->with(['mataKuliah', 'kelas'])->orderBy('id')->get();

        $berhasil = 0;
        $gagal = [];
        $berubah = [];   // jadwal yang benar-benar terbit / dicabut, untuk notifikasi
        foreach ($daftar as $j) {
            try {
                foreach ($langkah as $tujuan) {
                    if ($j->status !== $tujuan) {
                        $j = $this->manual->ubahStatus($j, $tujuan);
                    }
                }
                $berhasil++;
                $berubah[] = $j;
            } catch (JadwalTidakValidException $e) {
                $pertama = $e->hasil['bentrok'][0]['pesan'] ?? null;
                $gagal[] = ['jadwal' => ConflictDetectionService::deskripsi($j), 'pesan' => $pertama && $pertama !== $e->getMessage() ? $e->getMessage() . ' ' . $pertama : $e->getMessage()];
            }
        }

        if ($berubah && in_array($aksi, ['terbitkan', 'cabut'], true)) {
            $this->notifikasi->jadwalBerubah(new KoleksiEloquent($berubah), $aksi === 'terbitkan' ? 'terbit' : 'cabut');
        }

        ActivityLog::catat('publikasi', null, 'Publikasi massal (' . self::AKSI[$aksi] . "): $berhasil dari {$daftar->count()} jadwal berhasil" . ($semester ? ", semester $semester" : '') . ($kelasId ? ", kelas #$kelasId" : '') . '.');

        return ['berhasil' => $berhasil, 'total' => $daftar->count(), 'gagal' => $gagal];
    }

    /** @return array{0:string[],1:string[]} status asal dan urutan status tujuan */
    private function rencana(string $aksi): array
    {
        return match ($aksi) {
            'terbitkan' => [['approved'], ['published']],
            'cabut'     => [['published'], ['draft']],
        };
    }
}
