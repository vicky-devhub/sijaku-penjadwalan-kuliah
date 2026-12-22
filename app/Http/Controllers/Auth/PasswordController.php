<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/** Ganti kata sandi oleh pengguna sendiri. Mencabut tanda wajib_ganti_sandi bila ada. */
class PasswordController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password'         => ['required', 'confirmed', 'different:current_password', Rule::notIn([$user->username]), Password::min(8)->letters()->numbers()],
        ], [
            'current_password.required'         => 'Password saat ini wajib diisi.',
            'current_password.current_password' => 'Password saat ini salah.',
            'password.required'                 => 'Password baru wajib diisi.',
            'password.confirmed'                => 'Konfirmasi password baru tidak sama.',
            'password.different'                => 'Password baru harus berbeda dari password saat ini.',
            'password.not_in'                   => 'Password tidak boleh sama dengan username.',
            'password.min'                      => 'Password baru minimal 8 karakter.',
            'password.letters'                  => 'Password baru harus memuat huruf.',
            'password.numbers'                  => 'Password baru harus memuat angka.',
        ]);

        $wajib = (bool) $user->wajib_ganti_sandi;
        $user->forceFill(['password' => $data['password'], 'wajib_ganti_sandi' => false])->save();
        ActivityLog::catat('ubah', $user, 'Mengganti password akun ' . $user->username);

        return $wajib
            ? redirect()->route('dashboard')->with('status', 'password-updated')
            : back()->with('status', 'password-updated');
    }
}
