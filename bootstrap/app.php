<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Pemakaian di route: ->middleware('role:admin') atau ->middleware('role:admin,dosen')
        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
        ]);

        // Pemeriksaan peran harus berjalan SEBELUM pengikatan model. Bila tidak, pengguna tanpa hak akses
        // mendapat 404 untuk ID yang tidak ada dan 403 untuk ID yang ada, sehingga keberadaan data bocor.
        $middleware->prependToPriorityList(
            before: \Illuminate\Routing\Middleware\SubstituteBindings::class,
            prepend: \App\Http\Middleware\RoleMiddleware::class,
        );

        // Hanya host ini yang diterima (pola regex). Sesuaikan bila IP/jaringan berubah.
        $middleware->trustHosts(at: [
            '^localhost$',
            '^127\.0\.0\.1$',
            '^192\.168\.1\.\d{1,3}$',
            '^macbook-pro-macbook-2\.local$',
        ]);

        // Tahap 9: akun nonaktif keluar otomatis, kata sandi awal wajib diganti, dan header keamanan dasar
        $middleware->web(append: [
            \App\Http\Middleware\PastikanAkunAktif::class,
            \App\Http\Middleware\WajibGantiSandi::class,
            \App\Http\Middleware\HeaderKeamanan::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
