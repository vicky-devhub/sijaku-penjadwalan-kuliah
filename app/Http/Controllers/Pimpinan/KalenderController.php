<?php

namespace App\Http\Controllers\Pimpinan;

use App\Http\Controllers\Admin\KalenderController as KalenderAdmin;
use App\Support\TampilanJadwalPimpinan;
use Illuminate\Http\Request;

/**
 * Kalender Jadwal untuk pimpinan: tampilan sama dengan admin, hanya baca.
 * Bawaan hanya jadwal published (konsisten dengan Jadwal Dosen); pimpinan dapat memilih ikut melihat jadwal yang sedang ditinjau
 * (diberi penanda BELUM RESMI). Draf tidak pernah tampil. Tanpa tautan ubah dan tanpa penanda bentrok.
 */
class KalenderController extends KalenderAdmin
{
    protected function awalan(): string
    {
        return 'pimpinan';
    }

    protected function statusDitampilkan(Request $request): ?array
    {
        return TampilanJadwalPimpinan::status($request->query('tampil'));
    }

    protected function tandaiBentrok(): bool
    {
        return false;
    }
}
