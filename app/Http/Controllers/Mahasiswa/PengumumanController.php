<?php

namespace App\Http\Controllers\Mahasiswa;

use App\Http\Controllers\Controller;
use App\Services\JadwalPenggunaService;

class PengumumanController extends Controller
{
    public function index(JadwalPenggunaService $layanan)
    {
        $mhs = auth()->user()->mahasiswa;
        $daftar = $mhs
            ? $layanan->pengumumanMahasiswa($mhs)->with('pembuat')->paginate(10)
            : \App\Models\Pengumuman::whereRaw('1 = 0')->paginate(10);

        return view('mahasiswa.pengumuman', ['daftar' => $daftar, 'mhs' => $mhs]);
    }
}
