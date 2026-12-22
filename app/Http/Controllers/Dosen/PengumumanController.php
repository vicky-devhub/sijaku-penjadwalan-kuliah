<?php

namespace App\Http\Controllers\Dosen;

use App\Http\Controllers\Controller;
use App\Services\JadwalPenggunaService;

class PengumumanController extends Controller
{
    public function index(JadwalPenggunaService $layanan)
    {
        return view('dosen.pengumuman', ['daftar' => $layanan->pengumumanDosen()->with('pembuat')->paginate(10)]);
    }
}
