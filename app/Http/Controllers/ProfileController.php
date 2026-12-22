<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Profil sederhana: menampilkan data akun dan form ganti password.
 * (Pengganti ProfileController bawaan Breeze, yang mewajibkan email.)
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['user' => $request->user()->load('role')]);
    }
}
