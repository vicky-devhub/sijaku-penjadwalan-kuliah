<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\ResetSandiService;
use Illuminate\Http\Request;

/** Formulir "Lupa password": menerima username lalu mengirim tautan reset ke email akun. */
class LupaSandiController extends Controller
{
    public function create()
    {
        return view('auth.lupa-sandi');
    }

    public function store(Request $request, ResetSandiService $layanan)
    {
        $data = $request->validate(['username' => ['required', 'string', 'max:50']], ['username.required' => 'NIM / NIDN / username wajib diisi.']);

        $layanan->minta($data['username']);

        // Pesan sama untuk semua kasus (akun ada atau tidak, punya email atau tidak).
        return back()->with('status', 'Jika akun terdaftar dan memiliki alamat email, tautan untuk mengatur ulang kata sandi telah dikirim. Tautan berlaku ' . config('reset_sandi.berlaku_menit') . ' menit. Jika email tidak diterima, hubungi administrator program studi.');
    }
}
