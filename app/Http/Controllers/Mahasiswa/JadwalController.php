<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\Jadwal;
use App\Models\TahunAkademik;
use App\Services\JadwalPenggunaService;
use Illuminate\Http\Request;

/** Jadwal kuliah milik mahasiswa yang sedang masuk (kelas sendiri, hanya yang sudah dipublikasikan). */
class JadwalController extends Controller
{
    public function index(Request $request, JadwalPenggunaService $layanan)
    {
        $mhs = auth()->user()->mahasiswa;
        $hari = (int) $request->query('hari');
        $hari = array_key_exists($hari, Jadwal::HARI) ? $hari : null;

        $pilihan = $mhs ? $layanan->periodeMahasiswa($mhs) : collect();
        $ta = $layanan->pilihPeriode($pilihan, $request->query('periode'));
        $jadwal = $mhs ? $layanan->untukMahasiswa($mhs, $hari, $ta) : collect();

        return view('mahasiswa.jadwal', [
            'mhs'        => $mhs?->load('kelas'),
            'ta'         => $ta,
            'periodeAktif' => TahunAkademik::aktif(),
            'opsiPeriode'  => $pilihan->mapWithKeys(fn ($t) => [$t->id => $t->nama_lengkap])->all(),
            'kelasPeriode' => $mhs && $ta ? \App\Models\Kelas::whereIn('id', $mhs->idKelasPeriode($ta))->orderBy('kode')->pluck('kode')->all() : [],
            'hari'       => $hari,
            'kelompok'   => $layanan->perHari($jadwal),
            'ringkasan'  => $layanan->ringkasan($jadwal),
            'hariIni'    => now()->dayOfWeekIso,
            'perluAgama' => $mhs ? $layanan->agamaPerluDiisi($mhs) : false,
        ]);
    }
}
