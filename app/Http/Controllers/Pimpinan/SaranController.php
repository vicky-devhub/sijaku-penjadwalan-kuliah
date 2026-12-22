<?php

namespace App\Http\Controllers\Pimpinan;

use App\Http\Controllers\Controller;
use App\Models\Dosen;
use App\Models\MataKuliah;
use App\Models\Saran;
use App\Services\SaranService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Saran pimpinan kepada program studi. Setiap pimpinan hanya melihat saran miliknya sendiri. */
class SaranController extends Controller
{
    public function index()
    {
        $daftar = Saran::where('user_id', auth()->id())->withCount('balasan')->latest()->paginate(15);

        return view('pimpinan.saran.index', compact('daftar'));
    }

    public function create()
    {
        return view('pimpinan.saran.form', [
            'dosen' => Dosen::orderBy('nama_kunci')->pluck('nama_lengkap', 'id')->all(),
            'mataKuliah' => MataKuliah::orderBy('nama')->pluck('nama', 'id')->all(),
            'tujuan' => Saran::opsiTujuan(auth()->user()),
        ]);
    }

    public function store(Request $request, SaranService $layanan)
    {
        $data = $request->validate([
            'judul'          => ['required', 'string', 'max:200'],
            'kategori'       => ['required', Rule::in(array_keys(Saran::KATEGORI))],
            'tujuan'         => ['nullable', Rule::in(array_keys(Saran::opsiTujuan($request->user())))],   // kosong = Admin Program Studi
            'isi'            => ['required', 'string', 'min:10', 'max:5000'],
            'dosen_id'       => ['nullable', 'integer', 'exists:dosen,id'],
            'mata_kuliah_id' => ['nullable', 'integer', 'exists:mata_kuliah,id'],
        ]);

        $saran = $layanan->kirim($request->user(), $data);

        $pesan = "Saran terkirim kepada {$saran->label_tujuan}.";
        if ($layanan->penerima($saran->tujuan)->isEmpty()) {
            $pesan = "Saran tersimpan untuk {$saran->label_tujuan}, tetapi belum ada akun aktif dengan jabatan itu sehingga belum ada yang diberi tahu.";
        }

        return redirect()->route('pimpinan.saran.show', $saran)->with('success', $pesan);
    }

    public function show(Saran $saran)
    {
        abort_unless($saran->user_id === auth()->id(), 404);   // saran pimpinan lain tidak boleh dilihat

        return view('pimpinan.saran.show', ['saran' => $saran->load(['dosen', 'mataKuliah', 'balasan'])]);
    }
}
