<?php

namespace App\Services;

use App\Models\Jadwal;
use App\Models\Kelas;
use App\Models\PengajuanJadwal;
use App\Models\Penugasan;
use App\Models\Ruangan;
use App\Models\TahunAkademik;

/**
 * Laporan monitoring untuk pimpinan (Tahap 10F): beban SKS, pemakaian ruangan, kelas dan mata kuliah belum terjadwal,
 * serta status pengajuan jadwal. Seluruh angka mengikuti pilihan tampilan pimpinan (status jadwal yang boleh dilihat);
 * draf tidak pernah ikut dihitung. Hanya membaca data.
 */
class LaporanMonitoringService
{
    /** Jendela waktu kuliah per pekan (menit): Senin-Sabtu, 07.00-18.30. Dasar persentase pemakaian ruangan. */
    public const MENIT_PER_HARI = 690;
    public const HARI_KULIAH = 6;

    public function __construct(private RekapSksService $rekap) {}

    /**
     * @param  string[]  $status  status jadwal yang dihitung
     * @return array<string,mixed>
     */
    public function susun(TahunAkademik $ta, array $status): array
    {
        return [
            'beban'     => $this->beban($ta, $status),
            'ruangan'   => $this->ruangan($ta, $status),
            'belum'     => $this->belumTerjadwal($ta, $status),
            'pengajuan' => $this->pengajuan($ta),
            'jadwal'    => $this->hitungJadwal($ta, $status),
        ];
    }

    /** @return array{total:int,perStatus:array<string,int>} */
    private function hitungJadwal(TahunAkademik $ta, array $status): array
    {
        $per = Jadwal::resmi()->where('tahun_akademik_id', $ta->id)->whereIn('status', $status)
            ->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();

        return ['total' => array_sum($per), 'perStatus' => $per];
    }

    /** @return array<string,mixed> */
    private function beban(TahunAkademik $ta, array $status): array
    {
        $dosen = collect($this->rekap->susun($ta, ['status' => $status])['dosen']);
        $baris = fn ($d) => ['nama' => $d['nama'], 'kelompok' => $d['kategori'], 'wajib' => $d['wajib'], 'total' => $d['total'], 'beban' => $d['beban']];

        return [
            'dosen'  => $dosen->count(),
            'lebih'  => $dosen->where('beban', '>', 0)->count(),
            'kurang' => $dosen->where('beban', '<', 0)->count(),
            'sesuai' => $dosen->where('beban', 0)->count(),
            'daftarLebih'  => $dosen->where('beban', '>', 0)->sortByDesc('beban')->map($baris)->values()->all(),
            'daftarKurang' => $dosen->where('beban', '<', 0)->sortBy('beban')->map($baris)->values()->all(),
        ];
    }

    /** Satu baris per ruangan aktif, termasuk yang belum dipakai. @return array<string,mixed> */
    private function ruangan(TahunAkademik $ta, array $status): array
    {
        $jadwal = Jadwal::resmi()->where('tahun_akademik_id', $ta->id)->whereIn('status', $status)->whereNotNull('ruangan_id')
            ->get(['ruangan_id', 'hari', 'jam_mulai', 'jam_selesai'])->groupBy('ruangan_id');

        $batas = self::MENIT_PER_HARI * self::HARI_KULIAH;
        $baris = Ruangan::where('is_aktif', true)->orderBy('kode')->get()->map(function (Ruangan $r) use ($jadwal, $batas) {
            $sesi = $jadwal->get($r->id, collect());
            $menit = $sesi->sum(fn ($j) => max(0, self::menit($j->jam_selesai) - self::menit($j->jam_mulai)));

            return [
                'kode' => $r->kode, 'nama' => $r->nama, 'jenis' => $r->jenis, 'kapasitas' => $r->kapasitas,
                'sesi' => $sesi->count(), 'jam' => round($menit / 60, 1),
                'persen' => $batas > 0 ? (int) round(min(100, $menit / $batas * 100)) : 0,
            ];
        })->sortByDesc('persen')->values()->all();

        return [
            'baris'    => $baris,
            'terpakai' => count(array_filter($baris, fn ($b) => $b['sesi'] > 0)),
            'kosong'   => count(array_filter($baris, fn ($b) => $b['sesi'] === 0)),
        ];
    }

    /** @return array<string,mixed> */
    private function belumTerjadwal(TahunAkademik $ta, array $status): array
    {
        $penugasan = Penugasan::with(['mataKuliah', 'kelas', 'dosen'])
            ->where('tahun_akademik_id', $ta->id)
            ->whereDoesntHave('jadwal', fn ($q) => $q->whereNull('simulasi_id')->whereIn('status', $status))
            ->get()
            ->map(fn ($p) => [
                'mk' => $p->mataKuliah?->nama ?? '-', 'sks' => $p->mataKuliah ? $p->sks_efektif : 0,
                'kelas' => $p->kelas->pluck('nama')->sort()->implode(', ') ?: '-', 'dosen' => trim((string) $p->dosen?->nama_lengkap) ?: '-',
            ])->sortBy([['mk', 'asc'], ['kelas', 'asc']])->values()->all();

        $kelas = Kelas::with('semester')
            ->whereHas('semester', fn ($q) => $q->where('tahun_akademik_id', $ta->id))
            ->whereDoesntHave('jadwal', fn ($q) => $q->whereNull('simulasi_id')->whereIn('status', $status))
            ->get()
            ->map(fn ($k) => ['kelas' => $k->nama, 'semester' => $k->semester?->angka])
            ->sortBy([['semester', 'asc'], ['kelas', 'asc']])->values()->all();

        return ['penugasan' => $penugasan, 'kelas' => $kelas];
    }

    /** @return array<string,mixed> */
    private function pengajuan(TahunAkademik $ta): array
    {
        $daftar = PengajuanJadwal::where('tahun_akademik_id', $ta->id)->latest('id')->get();
        $hitung = $daftar->countBy('status');

        return [
            'menunggu'   => (int) $hitung->get('menunggu', 0),
            'disetujui'  => (int) $hitung->get('disetujui', 0),
            'ditolak'    => (int) $hitung->get('ditolak', 0),
            'dibatalkan' => (int) $hitung->get('dibatalkan', 0),
            'daftar'     => $daftar->take(10)->map(fn ($p) => [
                'semester' => $p->semester, 'status' => $p->label_status, 'jadwal' => $p->jumlah_jadwal,
                'diajukan' => $p->created_at?->format('d/m/Y'), 'diputuskan' => $p->diputuskan_pada?->format('d/m/Y') ?? '-',
                'catatan' => $p->catatan_putusan ?: '-',
            ])->all(),
        ];
    }

    private static function menit(?string $jam): int
    {
        [$h, $m] = array_pad(explode(':', (string) $jam), 2, 0);

        return (int) $h * 60 + (int) $m;
    }

    /** Lembar Excel: judul + baris per bagian. @return array<string,array{0:string[],1:array}> */
    public function lembar(array $d): array
    {
        $b = $d['beban'];
        $beban = [];
        foreach ([['Lebih', $b['daftarLebih']], ['Kurang', $b['daftarKurang']]] as [$ket, $isi]) {
            foreach ($isi as $x) {
                $beban[] = [$x['nama'], $x['kelompok'], $x['wajib'], $x['total'], $x['beban'], $ket];
            }
        }

        return [
            'Ringkasan' => [['Keterangan', 'Jumlah'], [
                ['Jadwal dihitung', $d['jadwal']['total']],
                ['Dosen bebannya lebih dari SKS wajib', $b['lebih']],
                ['Dosen bebannya kurang dari SKS wajib', $b['kurang']],
                ['Dosen bebannya sesuai', $b['sesuai']],
                ['Ruangan aktif terpakai', $d['ruangan']['terpakai']],
                ['Ruangan aktif belum dipakai', $d['ruangan']['kosong']],
                ['Mata kuliah (penugasan) belum terjadwal', count($d['belum']['penugasan'])],
                ['Kelas belum terjadwal', count($d['belum']['kelas'])],
                ['Pengajuan menunggu', $d['pengajuan']['menunggu']],
                ['Pengajuan disetujui', $d['pengajuan']['disetujui']],
                ['Pengajuan ditolak', $d['pengajuan']['ditolak']],
            ]],
            'Beban SKS' => [['Dosen', 'Kelompok', 'SKS Wajib', 'Total SKS', 'Selisih', 'Keterangan'], $beban],
            'Ruangan' => [['Kode', 'Nama', 'Jenis', 'Kapasitas', 'Sesi per Pekan', 'Jam per Pekan', 'Pemakaian (%)'],
                array_map(fn ($r) => [$r['kode'], $r['nama'], $r['jenis'], $r['kapasitas'] ?? '-', $r['sesi'], $r['jam'], $r['persen']], $d['ruangan']['baris'])],
            'Belum Terjadwal' => [['Jenis', 'Mata Kuliah / Kelas', 'Kelas', 'SKS', 'Dosen'], array_merge(
                array_map(fn ($p) => ['Mata kuliah', $p['mk'], $p['kelas'], $p['sks'], $p['dosen']], $d['belum']['penugasan']),
                array_map(fn ($k) => ['Kelas', $k['kelas'], '-', '-', 'Semester ' . ($k['semester'] ?? '-')], $d['belum']['kelas']))],
            'Pengajuan' => [['Semester', 'Status', 'Jadwal', 'Diajukan', 'Diputuskan', 'Catatan'],
                array_map(fn ($p) => [$p['semester'], $p['status'], $p['jadwal'], $p['diajukan'], $p['diputuskan'], $p['catatan']], $d['pengajuan']['daftar'])],
        ];
    }
}
