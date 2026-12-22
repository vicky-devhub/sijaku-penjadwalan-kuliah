<?php

namespace App\Http\Controllers\Dosen;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\TahunAkademik;
use App\Services\JadwalPenggunaService;
use Illuminate\Http\Request;

/** Jadwal mengajar milik dosen yang sedang masuk (hanya yang sudah dipublikasikan). */
class JadwalController extends Controller
{
    public function index(Request $request, JadwalPenggunaService $layanan)
    {
        $dosen = auth()->user()->dosen;
        $hari = (int) $request->query('hari');
        $hari = array_key_exists($hari, Jadwal::HARI) ? $hari : null;

        $pilihan = $dosen ? $layanan->periodeDosen($dosen) : collect();
        $ta = $layanan->pilihPeriode($pilihan, $request->query('periode'));
        $jadwal = $dosen ? $layanan->untukDosen($dosen, $hari, $ta) : collect();

        return view('dosen.jadwal', [
            'dosen'    => $dosen,
            'ta'       => $ta,
            'periodeAktif' => TahunAkademik::aktif(),
            'opsiPeriode'  => $pilihan->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap])->all(),
            'hari'     => $hari,
            'kelompok' => $layanan->perHari($jadwal),
            'ringkasan' => $layanan->ringkasan($jadwal),
            'hariIni'  => now()->dayOfWeekIso,
        ]);
    }
}
