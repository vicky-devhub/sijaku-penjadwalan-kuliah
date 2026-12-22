<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\LupaSandiController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\ResetSandiController;
use Illuminate\Support\Facades\Route;

// Registrasi publik DINONAKTIFKAN: akun dibuat oleh admin (atau impor).
// Tahap 11: pengguna dapat mereset kata sandi sendiri lewat email (akun tanpa email tetap lewat admin).

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('lupa-sandi', [LupaSandiController::class, 'create'])->name('password.request');
    Route::post('lupa-sandi', [LupaSandiController::class, 'store'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-sandi/{token}', [ResetSandiController::class, 'create'])->where('token', '[A-Za-z0-9]{64}')->middleware('throttle:20,1')->name('password.reset');
    Route::post('reset-sandi', [ResetSandiController::class, 'store'])->middleware('throttle:10,1')->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::put('password', [PasswordController::class, 'update'])->name('password.update');
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
});
