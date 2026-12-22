<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\TahunAkademik;
use App\Services\ConflictDetectionService;

class BentrokController extends Controller
{
    public function index(ConflictDetectionService $deteksi)
    {
        $ta = TahunAkademik::aktif();
        $daftar = $ta ? $deteksi->pindaiSemua($ta->id) : [];

        $ringkasan = collect($daftar)->countBy('jenis');

        return view('admin.bentrok.index', compact('ta', 'daftar', 'ringkasan'));
    }
}
