<?php

namespace App\Services;

use App\Models\BebanTambahan;
use App\Models\Dosen;
use App\Models\TahunAkademik;
use App\Support\TataRekapSks;

/**
 * Menyusun Rekap SKS Dosen satu tahun akademik.
 *
 * Sumber baris: jadwal resmi (bukan simulasi) dan beban tambahan yang diisi admin.
 * Satu baris = satu penugasan (mata kuliah yang diampu), kelasnya digabung; jumlah peserta = jumlah mahasiswa
 * seluruh kelasnya; SKS = SKS efektif penugasan (dihitung sekali, termasuk untuk kelas gabungan).
 */
class RekapSksService
{
    public function __construct(private EksporJadwalService $jadwalLayanan) {}

    /**
     * @param  array{status?:string|array|null,semua_dosen?:mixed}  $f
     * Dosen diurutkan per kategori, lalu menurut nama tanpa gelar.
     *
     * @return array{dosen:array<int,array<string,mixed>>,ringkasan:array<string,int>,peringatan:string[]}
     */
    public function susun(TahunAkademik $ta, array $f = []): array
    {
        $prodiSendiri = mb_strtoupper(PengaturanService::nilai('nama_prodi'));
        $baris = [];
        $tanpaDosen = $tanpaJumlah = 0;

        $jadwal = $this->jadwalLayanan->jadwal($ta, ['status' => $f['status'] ?? null]);
        foreach ($jadwal->groupBy('penugasan_id') as $kelompok) {
            $pertama = $kelompok->first();
            $p = $pertama->penugasan;
            $dosenId = $pertama->dosen_id ?? $p->dosen_id;
            if (! $dosenId) {
                $tanpaDosen++;
                continue;
            }

            $kelas = $kelompok->flatMap(fn ($j) => $j->kelas)->unique('id')->sortBy('kode', SORT_NATURAL | SORT_FLAG_CASE)->values();
            $jumlah = $kelas->pluck('jumlah_mhs')->filter(fn ($v) => $v !== null);
            if ($kelas->contains(fn ($k) => $k->jumlah_mhs === null)) {
                $tanpaJumlah++;
            }

            $baris[$dosenId][] = [
                'mk'      => $p->mataKuliah->nama,
                'kelas'   => $kelas->pluck('kode')->implode(', '),
                'peserta' => $jumlah->isEmpty() ? null : (int) $jumlah->sum(),
                'sks'     => $p->sks_efektif,
                'prodi'   => $prodiSendiri,
            ];
        }

        foreach (BebanTambahan::where('tahun_akademik_id', $ta->id)->get() as $b) {
            $baris[$b->dosen_id][] = [
                'mk' => $b->mata_kuliah, 'kelas' => (string) $b->kelas, 'peserta' => $b->jumlah_peserta, 'sks' => $b->sks, 'prodi' => mb_strtoupper($b->prodi),
            ];
        }

        $semua = (bool) ($f['semua_dosen'] ?? false);
        $dosen = Dosen::with('jabatanStruktural')
            ->when(! $semua, fn ($q) => $q->whereIn('id', array_keys($baris)))
            ->orderBy('nama_kunci')->get();

        $hasil = [];
        foreach ($dosen as $d) {
            $mine = $baris[$d->id] ?? [];
            usort($mine, fn ($a, $b) => strnatcasecmp($a['mk'], $b['mk']) ?: strnatcasecmp($a['kelas'], $b['kelas']));
            $total = array_sum(array_column($mine, 'sks'));

            $hasil[] = [
                'id'         => $d->id,
                'kategori'   => TataRekapSks::kelompokDari($d->kategori),
                'nama'       => trim($d->nama_lengkap),
                'kualifikasi' => $d->kualifikasi ?: '-',
                'status'     => $d->kode_status ?: '-',
                'fungsional' => mb_strtoupper($d->jabatan_fungsional ?: '-'),
                'struktural' => mb_strtoupper($d->jabatanStruktural?->nama ?: '-'),
                'wajib'      => $d->sks_wajib,
                'baris'      => $mine,
                'total'      => $total,
                'beban'      => $total - $d->sks_wajib,
            ];
        }

        $hasil = TataRekapSks::urutkan($hasil);        // Tetap Prodi, Tetap Luar Prodi, Luar Biasa, lalu belum diisi

        $peringatan = [];
        if ($tanpaDosen > 0) {
            $peringatan[] = "$tanpaDosen penugasan terjadwal belum memiliki dosen, sehingga tidak masuk rekap.";
        }
        if ($tanpaJumlah > 0) {
            $peringatan[] = "$tanpaJumlah baris memiliki kelas yang jumlah mahasiswanya belum diisi (kolom jumlah peserta dikosongkan atau kurang).";
        }

        return [
            'dosen' => $hasil,
            'ringkasan' => [
                'dosen'  => count($hasil),
                'sks'    => array_sum(array_column($hasil, 'total')),
                'lebih'  => count(array_filter($hasil, fn ($d) => $d['beban'] > 0)),
                'kurang' => count(array_filter($hasil, fn ($d) => $d['beban'] < 0)),
            ],
            'peringatan' => $peringatan,
        ];
    }

    public static function judul(): string
    {
        return 'REKAP SKS DOSEN PROGRAM STUDI ' . mb_strtoupper(PengaturanService::nilai('nama_prodi'));
    }

    public static function subjudul(TahunAkademik $ta): string
    {
        return 'SEMESTER ' . mb_strtoupper($ta->periode) . ' TAHUN AKADEMIK ' . $ta->kode;
    }

    /** @return array<string,mixed> rencana lembar (lihat TataRekapSks) */
    public function rencana(TahunAkademik $ta, array $susunan, ?string $penanda = null): array
    {
        return TataRekapSks::rencana(self::judul(), self::subjudul($ta) . ($penanda ? " ($penanda)" : ''), $susunan['dosen']);
    }
}
