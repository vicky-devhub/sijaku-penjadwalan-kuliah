<?php

namespace App\Http\Controllers\Dosen;

use App\Http\Controllers\Controller;
use App\Models\TahunAkademik;
use App\Services\JadwalPenggunaService;

class DashboardController extends Controller
{
    public function index(JadwalPenggunaService $layanan)
    {
        $dosen = auth()->user()->dosen;
        $sekarang = now();
        $data = ['dosen' => $dosen, 'ta' => TahunAkademik::aktif(), 'sekarang' => $sekarang];

        if (! $dosen) {
            return view('dashboard.dosen', $data + ['ada' => false]);
        }

        $jadwal = $layanan->untukDosen($dosen);

        return view('dashboard.dosen', $data + [
            'ada'        => true,
            'ringkasan'  => $layanan->ringkasan($jadwal),
            'hariIni'    => $layanan->hariIni($jadwal, $sekarang),
            'berikutnya' => $layanan->berikutnya($jadwal, $sekarang),
            'pengumuman' => $layanan->pengumumanDosen()->limit(3)->get(),
        ]);
    }
}
