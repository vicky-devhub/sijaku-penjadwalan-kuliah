<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Kotak masuk saran pimpinan hanya untuk pimpinan berjabatan penerima (lihat config/saran.php). */
class PenerimaSaran
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user()?->menerimaSaran()) {
            abort(403, 'Anda tidak memiliki hak akses ke halaman ini.');
        }

        return $next($request);
    }
}
