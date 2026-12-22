<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Pengguna bertanda wajib_ganti_sandi hanya dapat membuka halaman profil, mengganti kata sandi, dan keluar. */
class WajibGantiSandi
{
    private const DIIZINKAN = ['profile.edit', 'password.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->wajib_ganti_sandi && ! $request->routeIs(self::DIIZINKAN)) {
            return redirect()->route('profile.edit')->with('error', 'Demi keamanan, ganti kata sandi awal Anda terlebih dahulu.');
        }

        return $next($request);
    }
}
