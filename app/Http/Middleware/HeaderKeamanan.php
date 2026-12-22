<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Header keamanan dasar. Content-Security-Policy sengaja tidak dipasang: Alpine.js versi standar
 * membutuhkan 'unsafe-eval', sehingga CSP yang ketat akan merusak antarmuka tanpa menambah keamanan berarti.
 */
class HeaderKeamanan
{
    public function handle(Request $request, Closure $next): Response
    {
        $respons = $next($request);

        $respons->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $respons->headers->set('X-Content-Type-Options', 'nosniff');
        $respons->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $respons->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if ($request->isSecure()) {
            $respons->headers->set('Strict-Transport-Security', 'max-age=15552000');
        }

        return $respons;
    }
}
