<?php

namespace App\Services\Impor;

use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;

/**
 * Membaca berkas data dosen (xlsx, xls, csv) menjadi baris baku.
 *
 * Mengenali dua bentuk: tabel sederhana satu baris per dosen (templat impor), dan lembar
 * "REKAP SKS DOSEN" (judul di atas, kolom digabung per dosen, baris TOTAL). Pada bentuk kedua hanya baris
 * pertama tiap dosen yang berisi nama, jadi baris lanjutan dan baris TOTAL dilewati sendiri.
 */
class PembacaDosen
{
    public const JUDUL = ['Nama Dosen', 'Kualifikasi', 'Status', 'Jabatan Fungsional', 'Jabatan Struktural', 'SKS Wajib'];

    public const KUALIFIKASI = ['S1', 'S2', 'S3'];

    private const ALIAS = [
        'nama'       => ['nama_dosen', 'nama', 'dosen', 'nama_lengkap'],
        'kualifikasi' => ['kualifikasi', 'pendidikan', 'pendidikan_terakhir'],
        'kode_status' => ['status', 'status_dosen', 'kode_status'],
        'fungsional' => ['jabatan_fungsional', 'jabfung', 'fungsional'],
        'struktural' => ['jabatan_struktural', 'struktural', 'jabatan'],
        'sks_wajib'  => ['sks_wajib', 'sks_wajib_dosen', 'wajib_sks'],
    ];

    /** Isian yang berarti "tidak ada". */
    private const KOSONG = ['-', '_', '--', '—', '–', 'n/a', 'na', 'tidak ada'];

    /** Judul kolom dicari pada sekian baris pertama (lembar rekap memiliki judul di baris 1-2). */
    private const BATAS_CARI_JUDUL = 15;

    public function baca(string $pathRelatif, string $ekstensi): array
    {
        if (! in_array(strtolower($ekstensi), ['xlsx', 'xls', 'csv'], true)) {
            throw new RuntimeException('Jenis berkas tidak didukung. Gunakan xlsx, xls, atau csv.');
        }
        $lembar = Excel::toArray(new \stdClass(), $pathRelatif, 'local');

        return $this->dariTabel($lembar[0] ?? []);
    }

    /**
     * @param  array<int,array<int,mixed>>  $tabel
     * @return array{baris:array<int,array<string,mixed>>,ditolak:array<int,array{no:int,teks:string,alasan:string}>}
     */
    public function dariTabel(array $tabel): array
    {
        $tabel = array_values($tabel);
        if (! $tabel) {
            throw new RuntimeException('Berkas kosong.');
        }

        $awal = $peta = null;
        foreach (array_slice($tabel, 0, self::BATAS_CARI_JUDUL, true) as $i => $sel) {
            $kandidat = self::petaKolom($sel);
            if (isset($kandidat['nama'])) {
                [$awal, $peta] = [$i, $kandidat];
                break;
            }
        }
        if ($peta === null) {
            throw new RuntimeException('Kolom NAMA DOSEN tidak ditemukan. Gunakan templat impor atau lembar Rekap SKS Dosen.');
        }

        $baris = [];
        $ditolak = [];
        foreach (array_slice($tabel, $awal + 1, null, true) as $i => $sel) {
            $no = $i + 1;
            $ambil = fn (string $k) => isset($peta[$k]) ? ($sel[$peta[$k]] ?? null) : null;

            $nama = self::teks($ambil('nama'));
            if ($nama === null || preg_match('/^total\b/iu', $nama)) {
                continue;                       // baris kosong, baris lanjutan sel gabungan, atau baris TOTAL
            }
            if (! preg_match('/\p{L}{2}/u', $nama)) {
                $ditolak[] = ['no' => $no, 'teks' => $nama, 'alasan' => 'Nama dosen tidak valid.'];
                continue;
            }

            $catatan = [];
            $kualifikasi = self::tanpaKosong($ambil('kualifikasi'));
            if ($kualifikasi !== null) {
                $norm = strtoupper(str_replace([' ', '.'], '', $kualifikasi));
                if (in_array($norm, self::KUALIFIKASI, true)) {
                    $kualifikasi = $norm;
                } else {
                    $catatan[] = "Kualifikasi \"$kualifikasi\" tidak dikenal (S1, S2, atau S3); dilewati.";
                    $kualifikasi = null;
                }
            }

            $kode = self::tanpaKosong($ambil('kode_status'));
            if ($kode !== null) {
                $kode = mb_strtoupper($kode);
                if (mb_strlen($kode) > 10) {
                    $catatan[] = "Status \"$kode\" lebih dari 10 karakter; dilewati.";
                    $kode = null;
                }
            }

            $sks = null;
            $mentahSks = self::tanpaKosong($ambil('sks_wajib'));
            if ($mentahSks !== null) {
                if (is_numeric(str_replace(',', '.', (string) $mentahSks)) && (float) str_replace(',', '.', (string) $mentahSks) >= 0 && (float) str_replace(',', '.', (string) $mentahSks) <= 24) {
                    $sks = (int) round((float) str_replace(',', '.', (string) $mentahSks));
                } else {
                    $catatan[] = "SKS wajib \"$mentahSks\" tidak valid (angka 0 sampai 24); diabaikan.";
                }
            }

            $baris[] = [
                'no'          => $no,
                'nama'        => $nama,
                'kualifikasi' => $kualifikasi,
                'kode_status' => $kode,
                'fungsional'  => self::tanpaKosong($ambil('fungsional')),
                'struktural'  => self::tanpaKosong($ambil('struktural')),
                'sks_wajib'   => $sks,
                'catatan'     => $catatan,
            ];
        }

        return ['baris' => $baris, 'ditolak' => $ditolak];
    }

    /** @return array<string,int> kunci baku => indeks kolom */
    private static function petaKolom(array $sel): array
    {
        $peta = [];
        foreach ($sel as $i => $judul) {
            $norm = trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim((string) $judul))), '_');
            foreach (self::ALIAS as $baku => $daftar) {
                if (in_array($norm, $daftar, true) && ! isset($peta[$baku])) {
                    $peta[$baku] = $i;
                }
            }
        }

        return $peta;
    }

    private static function teks(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $t = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $t === '' ? null : $t;
    }

    private static function tanpaKosong(mixed $v): ?string
    {
        $t = self::teks($v);

        return ($t === null || in_array(mb_strtolower($t), self::KOSONG, true)) ? null : $t;
    }
}
