<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Halaman persetujuan jadwal hanya untuk pimpinan berjabatan penyetuju (lihat config/persetujuan.php). */
class PenyetujuJadwal
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->bolehMenyetujuiJadwal()) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman ini.');
        }

        return $next($request);
    }
}
