<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Models\TahunAkademik;
use App\Services\JadwalPenggunaService;

class DashboardController extends Controller
{
    public function index(JadwalPenggunaService $layanan)
    {
        $mhs = auth()->user()->mahasiswa;
        $sekarang = now();
        $data = ['mhs' => $mhs, 'ta' => TahunAkademik::aktif(), 'sekarang' => $sekarang];

        if (! $mhs) {
            return view('dashboard.mahasiswa', $data + ['ada' => false]);
        }

        $mhs->load('kelas.semester');
        $jadwal = $layanan->untukMahasiswa($mhs);

        return view('dashboard.mahasiswa', $data + [
            'ada'        => true,
            'ringkasan'  => $layanan->ringkasan($jadwal),
            'hariIni'    => $layanan->hariIni($jadwal, $sekarang),
            'berikutnya' => $layanan->berikutnya($jadwal, $sekarang),
            'pengumuman' => $layanan->pengumumanMahasiswa($mhs)->limit(3)->get(),
            'perluAgama' => $layanan->agamaPerluDiisi($mhs),
        ]);
    }
}
