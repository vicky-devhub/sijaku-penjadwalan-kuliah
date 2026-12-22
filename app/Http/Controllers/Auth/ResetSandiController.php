<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\ResetSandiService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** Halaman tautan reset: pasang kata sandi baru. */
class ResetSandiController extends Controller
{
    public function create(string $token, ResetSandiService $layanan)
    {
        $user = $layanan->pemilik($token);

        return view('auth.reset-sandi', ['token' => $token, 'user' => $user]);
    }

    public function store(Request $request, ResetSandiService $layanan)
    {
        $request->validate(['token' => ['required', 'string', 'max:100']]);
        $user = $layanan->pemilik($request->input('token'));
        if (! $user) {
            return redirect()->route('password.request')->withErrors(['username' => 'Tautan reset tidak valid atau sudah kedaluwarsa. Silakan minta tautan baru.']);
        }

        $data = $request->validate([
            'password' => ['required', 'confirmed', 'not_in:' . $user->username, Password::min(8)->letters()->numbers()],
        ], [
            'password.required'  => 'Password baru wajib diisi.',
            'password.confirmed' => 'Konfirmasi password baru tidak sama.',
            'password.not_in'    => 'Password tidak boleh sama dengan username.',
            'password.min'       => 'Password baru minimal 8 karakter.',
            'password.letters'   => 'Password baru harus memuat huruf.',
            'password.numbers'   => 'Password baru harus memuat angka.',
        ]);

        $layanan->setel($request->input('token'), $data['password']);

        return redirect()->route('login')->with('status', 'Kata sandi berhasil diubah. Silakan masuk dengan kata sandi baru.');
    }
}
