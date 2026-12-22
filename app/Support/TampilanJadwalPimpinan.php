<?php

namespace App\Support;

/**
 * Jadwal mana yang boleh dilihat pimpinan (Tahap 10E-1).
 * Bawaan hanya yang dipublikasikan; pimpinan dapat memilih ikut melihat jadwal yang sedang ditinjau agar bisa memberi saran
 * sebelum terbit. Draf tidak pernah ditampilkan ke pimpinan.
 */
class TampilanJadwalPimpinan
{
    public const BAWAAN = 'resmi';

    public const PILIHAN = [
        'resmi'      => ['label' => 'Dipublikasikan',                    'status' => ['published']],
        'peninjauan' => ['label' => 'Dalam peninjauan',                  'status' => ['under_review', 'approved']],
        'semua'      => ['label' => 'Dipublikasikan + dalam peninjauan', 'status' => ['published', 'under_review', 'approved']],
    ];

    public const PENANDA = 'BELUM RESMI';
    public const KETERANGAN = 'Memuat jadwal yang belum dipublikasikan dan masih dapat berubah.';

    /** Kunci yang sah; nilai lain jatuh ke bawaan. */
    public static function kunci(?string $kunci): string
    {
        return isset(self::PILIHAN[$kunci ?? '']) ? $kunci : self::BAWAAN;
    }

    /** @return string[] */
    public static function status(?string $kunci): array
    {
        return self::PILIHAN[self::kunci($kunci)]['status'];
    }

    /** @return array<string,string> kunci => label (untuk kotak pilihan) */
    public static function opsi(): array
    {
        return array_map(fn ($p) => $p['label'], self::PILIHAN);
    }

    /** Pilihan selain bawaan; bawaan dipakai sebagai teks "kosong" kotak pilihan. @return array<string,string> */
    public static function opsiTambahan(): array
    {
        return array_diff_key(self::opsi(), [self::BAWAAN => 1]);
    }

    public static function labelBawaan(): string
    {
        return self::PILIHAN[self::BAWAAN]['label'];
    }

    /** Apakah pilihan ini memuat jadwal yang belum dipublikasikan. */
    public static function belumResmi(?string $kunci): bool
    {
        return self::kunci($kunci) !== self::BAWAAN;
    }
}
