<?php

namespace App\Services\Impor;

use Maatwebsite\Excel\Facades\Excel;
use RuntimeException;

/**
 * Membaca berkas data mahasiswa (xlsx, xls, csv) menjadi baris baku:
 * nim, nama, jenis_kelamin, kelas, agama, angkatan, kelas_tambahan (+ nomor baris pada berkas).
 */
class PembacaMahasiswa
{
    public const JUDUL = ['NIM', 'Nama', 'Jenis Kelamin', 'Kelas', 'Agama', 'Angkatan', 'Kelas Tambahan'];

    private const ALIAS = [
        'nim'            => ['nim', 'npm', 'nomor_induk', 'no_induk', 'nomor_induk_mahasiswa'],
        'nama'           => ['nama', 'nama_mahasiswa', 'nama_lengkap'],
        'jenis_kelamin'  => ['jenis_kelamin', 'jk', 'l_p', 'kelamin', 'gender'],
        'kelas'          => ['kelas', 'kls', 'kode_kelas'],
        'agama'          => ['agama'],
        'angkatan'       => ['angkatan', 'tahun_masuk', 'thn_masuk'],
        'kelas_tambahan' => ['kelas_tambahan', 'kelas_lain', 'kelas_tambah'],
    ];

    public function baca(string $pathRelatif, string $ekstensi): array
    {
        if (! in_array(strtolower($ekstensi), ['xlsx', 'xls', 'csv'], true)) {
            throw new RuntimeException('Jenis berkas tidak didukung. Gunakan xlsx, xls, atau csv.');
        }
        $lembar = Excel::toArray(new \stdClass(), $pathRelatif, 'local');

        return $this->dariTabel($lembar[0] ?? []);
    }

    /**
     * @param  array<int,array<int,mixed>>  $tabel  baris pertama = judul kolom
     * @return array{baris:array,ditolak:array<int,array{no:int,teks:string,alasan:string}>}
     */
    public function dariTabel(array $tabel): array
    {
        $tabel = array_values($tabel);
        if (! $tabel) {
            throw new RuntimeException('Berkas kosong.');
        }

        $peta = [];
        foreach ($tabel[0] as $i => $judul) {
            $norm = trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim((string) $judul))), '_');
            foreach (self::ALIAS as $baku => $daftar) {
                if (in_array($norm, $daftar, true) && ! isset($peta[$baku])) {
                    $peta[$baku] = $i;
                }
            }
        }
        $hilang = array_values(array_filter(['nim', 'nama'], fn ($k) => ! isset($peta[$k])));
        if ($hilang) {
            throw new RuntimeException('Kolom wajib tidak ditemukan: ' . implode(', ', array_map('strtoupper', $hilang)) . '. Gunakan templat impor.');
        }

        $baris = [];
        $ditolak = [];
        foreach (array_slice($tabel, 1, null, true) as $i => $sel) {
            $no = $i + 1;
            $ambil = fn (string $k) => isset($peta[$k]) ? ($sel[$peta[$k]] ?? null) : null;
            $mentah = array_map(fn ($k) => $ambil($k), array_keys($peta));
            if (! array_filter($mentah, fn ($v) => $v !== null && trim((string) $v) !== '')) {
                continue;
            }

            $r = [
                'no'             => $no,
                'teks'           => implode(' | ', array_map(fn ($v) => trim((string) $v), $mentah)),
                'nim'            => self::nim($ambil('nim')),
                'nama'           => self::teks($ambil('nama')),
                'jenis_kelamin'  => self::teks($ambil('jenis_kelamin')),
                'kelas'          => self::teks($ambil('kelas')),
                'agama'          => self::teks($ambil('agama')),
                'angkatan'       => $ambil('angkatan'),
                'kelas_tambahan' => self::teks($ambil('kelas_tambahan')),
            ];

            if ($r['nim'] === null) {
                $ditolak[] = ['no' => $no, 'teks' => $r['teks'], 'alasan' => 'NIM kosong.'];
                continue;
            }
            if ($r['nama'] === null) {
                $ditolak[] = ['no' => $no, 'teks' => $r['teks'], 'alasan' => 'Nama kosong.'];
                continue;
            }
            $baris[] = $r;
        }

        return ['baris' => $baris, 'ditolak' => $ditolak];
    }

    /** NIM sebagai teks: angka Excel (termasuk float) diubah tanpa notasi ilmiah; spasi dan apostrof dibuang. */
    public static function nim(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_float($v) || is_int($v)) {
            $t = number_format((float) $v, 0, '', '');
        } else {
            $t = preg_replace('/[\s\'`]+/u', '', (string) $v);
        }

        return $t === '' ? null : $t;
    }

    private static function teks(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        $t = trim(preg_replace('/\s+/', ' ', (string) $v));

        return $t === '' ? null : $t;
    }
}
