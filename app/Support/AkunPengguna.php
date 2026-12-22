<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Membuat / memperbarui akun login untuk dosen dan mahasiswa dari formulir admin.
 * Username default: NIDN (dosen) atau NIM (mahasiswa).
 */
class AkunPengguna
{
    /** Aturan validasi untuk kolom akun pada formulir. */
    public static function aturan(?User $akun = null): array
    {
        return [
            'buat_akun'  => ['nullable', 'boolean'],
            'username'   => ['nullable', 'string', 'max:50', 'alpha_dash', Rule::unique('users', 'username')->ignore($akun?->id)],
            'password'   => ['nullable', 'string', 'min:8', 'max:100'],
            'akun_aktif' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Sinkronkan akun. Mengembalikan User (baru/ada) atau null bila tidak ada akun.
     * Dipanggil di dalam transaksi database sehingga kegagalan akun membatalkan seluruh simpanan.
     */
    public static function sinkron(Request $request, ?User $akun, string $namaRole, string $nama, ?string $usernameDefault): ?User
    {
        if ($akun) {
            $data = ['name' => $nama];
            if ($request->has('akun_aktif')) {   // formulir selalu mengirimnya; permintaan lain tidak mengubah status akun
                $data['is_aktif'] = $request->boolean('akun_aktif');
            }
            if (filled($request->input('username'))) {
                $data['username'] = $request->input('username');
            }
            if (filled($request->input('password'))) {
                $data['password'] = $request->input('password');
                $data['wajib_ganti_sandi'] = true;   // kata sandi diatur admin: pengguna wajib menggantinya saat masuk
            }
            $akun->update($data);
            return $akun;
        }

        if (! $request->boolean('buat_akun')) {
            return null;
        }

        $username = $request->input('username') ?: $usernameDefault;
        if (blank($username)) {
            throw ValidationException::withMessages(['username' => 'Username wajib diisi untuk membuat akun.']);
        }
        if (User::where('username', $username)->exists()) {
            throw ValidationException::withMessages(['username' => 'Username sudah dipakai akun lain.']);
        }
        if (blank($request->input('password'))) {
            throw ValidationException::withMessages(['password' => 'Password awal wajib diisi untuk membuat akun.']);
        }

        return User::create([
            'name'     => $nama,
            'username' => $username,
            'password' => $request->input('password'),
            'role_id'  => Role::where('nama', $namaRole)->value('id'),
            'is_aktif' => true,
            'wajib_ganti_sandi' => true,
        ]);
    }
}
