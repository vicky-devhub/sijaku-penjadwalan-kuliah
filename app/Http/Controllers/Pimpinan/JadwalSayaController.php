<?php

namespace App\Http\Controllers\Pimpinan;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\TahunAkademik;
use App\Services\JadwalPenggunaService;
use Illuminate\Http\Request;

/** Jadwal mengajar pimpinan yang juga dosen (akunnya ditautkan ke data dosen). Hanya baca, hanya jadwal yang dipublikasikan. */
class JadwalSayaController extends Controller
{
    public function index(Request $request, JadwalPenggunaService $layanan)
    {
        abort_unless($request->user()->punyaDataDosen(), 403, 'Akun Anda belum ditautkan ke data dosen.');

        $dosen = $request->user()->dosen;
        $hari = (int) $request->query('hari');
        $hari = array_key_exists($hari, Jadwal::HARI) ? $hari : null;
        $jadwal = $layanan->untukDosen($dosen, $hari);

        return view('dosen.jadwal', [
            'dosen'     => $dosen,
            'ta'        => TahunAkademik::aktif(),
            'hari'      => $hari,
            'kelompok'  => $layanan->perHari($jadwal),
            'ringkasan' => $layanan->ringkasan($jadwal),
            'hariIni'   => now()->dayOfWeekIso,
            'rute'      => 'pimpinan.jadwal-saya.index',
        ]);
    }
}
