<?php

namespace App\Services\Impor;

use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;

/**
 * Membaca berkas impor (xlsx, xls, csv, pdf) menjadi baris baku:
 * kelas, mata_kuliah, sks, hari, jam_mulai, jam_selesai, ruangan, dosen (+ no baris).
 * Berkas diambil dari disk 'local' (storage/app/private).
 */
class PembacaBerkas
{
    public const KOLOM = ['kelas', 'mata_kuliah', 'sks', 'hari', 'jam_mulai', 'jam_selesai', 'ruangan', 'dosen'];

    /** Alias judul kolom (sudah dinormalkan: huruf kecil, selain huruf/angka menjadi _). */
    private const ALIAS = [
        'kelas'       => ['kelas', 'kls', 'kode_kelas'],
        'mata_kuliah' => ['mata_kuliah', 'matakuliah', 'nama_mata_kuliah', 'mk', 'nama_mk'],
        'sks'         => ['sks'],
        'hari'        => ['hari'],
        'jam_mulai'   => ['jam_mulai', 'mulai', 'waktu_mulai'],
        'jam_selesai' => ['jam_selesai', 'selesai', 'waktu_selesai'],
        'jam'         => ['jam', 'waktu'],
        'ruangan'     => ['ruangan', 'ruang', 'kode_ruangan'],
        'dosen'       => ['dosen', 'nama_dosen', 'dosen_pengampu', 'pengampu'],
    ];

    private const NOMOR_HARI = ['senin' => 1, 'selasa' => 2, 'rabu' => 3, 'kamis' => 4, 'jumat' => 5, "jum'at" => 5, 'sabtu' => 6];

    public function __construct(private PdfTeks $pdf, private PdfJadwalParser $parserPdf)
    {
    }

    /**
     * @return array{sumber:string, baris:array<int,array>, ditolak:array<int,array{no:int,teks:string,alasan:string}>}
     */
    public function baca(string $pathRelatif, string $ekstensi): array
    {
        $ekstensi = strtolower($ekstensi);

        if ($ekstensi === 'pdf') {
            $hasil = $this->parserPdf->parse($this->pdf->baris(Storage::disk('local')->path($pathRelatif)));

            return ['sumber' => 'pdf', 'baris' => $hasil['baris'], 'ditolak' => $hasil['gagal']];
        }
        if (! in_array($ekstensi, ['xlsx', 'xls', 'csv'], true)) {
            throw new RuntimeException('Jenis berkas tidak didukung.');
        }

        $lembar = Excel::toArray(new \stdClass(), $pathRelatif, 'local');

        return ['sumber' => 'excel'] + $this->dariTabel($lembar[0] ?? []);
    }

    /**
     * @param  array<int,array<int,mixed>>  $tabel  baris pertama = judul kolom
     * @return array{baris:array,ditolak:array}
     */
    public function dariTabel(array $tabel): array
    {
        $tabel = array_values($tabel);
        if (! $tabel) {
            throw new RuntimeException('Berkas kosong.');
        }

        $peta = [];   // nama baku => indeks kolom
        foreach ($tabel[0] as $i => $judul) {
            $norm = trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim((string) $judul))), '_');
            foreach (self::ALIAS as $baku => $daftar) {
                if (in_array($norm, $daftar, true) && ! isset($peta[$baku])) {
                    $peta[$baku] = $i;
                }
            }
        }
        $wajib = ['kelas', 'mata_kuliah', 'sks'];
        $hilang = array_values(array_filter($wajib, fn ($k) => ! isset($peta[$k])));
        if ($hilang) {
            throw new RuntimeException('Kolom wajib tidak ditemukan: ' . implode(', ', $hilang) . '. Gunakan templat impor.');
        }

        $baris = [];
        $ditolak = [];
        foreach (array_slice($tabel, 1, null, true) as $i => $sel) {
            $no = $i + 1;   // nomor baris pada berkas (judul = baris 1)
            $ambil = fn (string $k) => isset($peta[$k]) ? ($sel[$peta[$k]] ?? null) : null;
            $mentah = array_map(fn ($k) => $ambil($k), array_keys($peta));
            if (! array_filter($mentah, fn ($v) => $v !== null && trim((string) $v) !== '')) {
                continue;   // baris kosong
            }

            $mulai = $ambil('jam_mulai');
            $selesai = $ambil('jam_selesai');
            if (($mulai === null || trim((string) $mulai) === '') && ($jam = $ambil('jam')) !== null && trim((string) $jam) !== '') {
                $bagian = preg_split('/\s*[-–]\s*/u', trim((string) $jam));
                if (count($bagian) === 2) {
                    [$mulai, $selesai] = $bagian;
                }
            }

            $r = [
                'no'          => $no,
                'teks'        => implode(' | ', array_map(fn ($v) => trim((string) $v), $mentah)),
                'kelas'       => $this->teks($ambil('kelas')),
                'mata_kuliah' => $this->teks($ambil('mata_kuliah')),
                'sks'         => $ambil('sks'),
                'hari'        => $ambil('hari'),
                'jam_mulai'   => $mulai,
                'jam_selesai' => $selesai,
                'ruangan'     => $this->teks($ambil('ruangan')),
                'dosen'       => $this->teks($ambil('dosen')),
            ];

            if ($galat = $this->bakukan($r)) {
                $ditolak[] = ['no' => $no, 'teks' => $r['teks'], 'alasan' => $galat];
                continue;
            }
            $baris[] = $r;
        }

        return ['baris' => $baris, 'ditolak' => $ditolak];
    }

    /** Ubah SKS, hari, jam menjadi bentuk baku. Mengembalikan pesan galat atau null. */
    private function bakukan(array &$r): ?string
    {
        if ($r['mata_kuliah'] === '' || $r['mata_kuliah'] === null) {
            return 'Mata kuliah kosong.';
        }
        if ($r['kelas'] === '' || $r['kelas'] === null) {
            return 'Kelas kosong.';
        }
        if (! is_numeric($r['sks']) || (int) $r['sks'] != $r['sks'] || (int) $r['sks'] < 1 || (int) $r['sks'] > 6) {
            return 'SKS harus bilangan bulat 1 sampai 6.';
        }
        $r['sks'] = (int) $r['sks'];

        $adaHari = $r['hari'] !== null && trim((string) $r['hari']) !== '';
        $adaJam = ($r['jam_mulai'] !== null && trim((string) $r['jam_mulai']) !== '') || ($r['jam_selesai'] !== null && trim((string) $r['jam_selesai']) !== '');
        if (! $adaHari && ! $adaJam) {
            $r['hari'] = $r['jam_mulai'] = $r['jam_selesai'] = null;   // hanya penugasan

            return null;
        }
        if (! $adaHari || ! $adaJam) {
            return 'Hari dan jam harus diisi bersama-sama (atau dikosongkan keduanya untuk impor penugasan saja).';
        }

        $hari = is_numeric($r['hari']) ? (int) $r['hari'] : (self::NOMOR_HARI[mb_strtolower(trim((string) $r['hari']))] ?? 0);
        if ($hari < 1 || $hari > 6) {
            return 'Hari tidak valid (gunakan Senin sampai Sabtu).';
        }
        $r['hari'] = $hari;

        $mulai = self::jam($r['jam_mulai']);
        $selesai = self::jam($r['jam_selesai']);
        if ($mulai === null || $selesai === null) {
            return 'Jam tidak valid (gunakan format 07.30 atau 07:30).';
        }
        if ($selesai <= $mulai) {
            return 'Jam selesai harus lebih besar dari jam mulai.';
        }
        $r['jam_mulai'] = $mulai;
        $r['jam_selesai'] = $selesai;
        if ($r['ruangan'] === null || $r['ruangan'] === '') {
            return 'Ruangan kosong pada baris yang memuat jadwal.';
        }

        return null;
    }

    /** "07.30", "7:30", "07:30:00", pecahan hari Excel (0.3125), atau objek tanggal. Mengembalikan "HH:MM" atau null. */
    public static function jam(mixed $nilai): ?string
    {
        if ($nilai instanceof \DateTimeInterface) {
            return $nilai->format('H:i');
        }
        // Angka desimal: Excel menyimpan jam sebagai pecahan hari (0.3125), atau "07.30" yang terbaca angka 7.3
        if (is_float($nilai) || is_int($nilai) || (is_string($nilai) && is_numeric($nilai) && str_contains($nilai, '.') && ! preg_match('/^\d{1,2}\.\d{2}$/', trim($nilai)))) {
            $v = (float) $nilai;
            if ($v > 0 && $v < 1) {
                $menit = (int) round($v * 1440);

                return $menit < 1440 ? sprintf('%02d:%02d', intdiv($menit, 60), $menit % 60) : null;
            }
            if (is_float($nilai) && $v >= 1 && $v < 24) {
                $h = (int) floor($v);
                $m = (int) round(($v - $h) * 100);

                return $m <= 59 ? sprintf('%02d:%02d', $h, $m) : null;
            }

            return null;
        }
        if (preg_match('/^\s*(\d{1,2})[.:](\d{2})(?:[.:]\d{2})?\s*$/', (string) $nilai, $m)) {
            return ((int) $m[1] <= 23 && (int) $m[2] <= 59) ? sprintf('%02d:%02d', $m[1], $m[2]) : null;
        }

        return null;
    }

    private function teks(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $t = trim(preg_replace('/\s+/', ' ', (string) $v));

        return $t === '' ? null : $t;
    }
}
