<?php

namespace App\Support;

/**
 * Mencegah "formula injection" pada Excel/CSV: sel teks yang diawali = + - @ (atau tab / CR) dianggap rumus
 * oleh Excel. Awalan apostrof membuatnya tampil sebagai teks biasa. Angka dan nilai bukan teks tidak diubah.
 */
class AmanSpreadsheet
{
    public static function bersihkan(mixed $nilai): mixed
    {
        if (is_string($nilai) && $nilai !== '-' && preg_match('/^[=+\-@\t\r]/', $nilai)) {
            return "'" . $nilai;
        }

        return $nilai;
    }
}
