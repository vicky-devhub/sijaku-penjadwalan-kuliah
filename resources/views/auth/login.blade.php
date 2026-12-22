<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Masuk | {{ \App\Services\PengaturanService::nilai('nama_singkat_aplikasi') }} {{ \App\Services\PengaturanService::nilai('nama_prodi') }} {{ \App\Services\PengaturanService::nilai('singkatan_institusi') }}</title>
    @include('layouts.tema')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 antialiased">
<div class="flex min-h-screen flex-col lg:flex-row">

    {{-- Panel identitas: warna polos, atau gambar latar dengan lapisan warna agar tulisan terbaca --}}
    @php
        $warna  = \App\Services\PengaturanService::warnaLogin();
        $latar  = \App\Services\LatarLoginService::url();
        $terang = ! $latar && \App\Services\PengaturanService::warnaTerang($warna);   // di atas gambar teks selalu putih
        $teks   = $terang ? 'text-slate-900' : 'text-white';
        $teks2  = $terang ? 'text-slate-700' : 'text-white/80';
    @endphp
    <div class="relative flex flex-1 flex-col justify-center overflow-hidden px-8 py-12 lg:px-16 {{ $teks }}"
         style="background-color: {{ $warna }};@if ($latar) background-image: url('{{ $latar }}'); background-size: cover; background-position: center;@endif">
        @if ($latar)
            <div class="absolute inset-0" style="background-color: {{ $warna }}; opacity: {{ \App\Services\PengaturanService::overlayLogin() }}"></div>
        @endif
        <div class="relative">
            @if ($logoUrl = \App\Services\LogoService::url())
                <img src="{{ $logoUrl }}" alt="Logo" class="mb-6 h-16 w-16 rounded-full border-2 border-[color:var(--tema-aksen)] bg-white object-contain p-1">
            @else
                <span class="mb-6 flex h-16 w-16 items-center justify-center rounded-full border-2 border-[color:var(--tema-aksen)] text-sm font-bold text-[color:var(--tema-aksen)]">{{ \App\Services\PengaturanService::nilai('singkatan_institusi') }}</span>
            @endif
            <h1 class="text-2xl font-bold leading-snug lg:text-3xl">{{ \App\Services\PengaturanService::nilai('nama_aplikasi') }}</h1>
            <div class="mt-4 h-1 w-16 rounded bg-[color:var(--tema-aksen)]"></div>
            <p class="mt-4 {{ $teks2 }}">Program Studi {{ \App\Services\PengaturanService::nilai('nama_prodi') }}</p>
            <p class="{{ $teks2 }}">{{ \App\Services\PengaturanService::nilai('nama_fakultas') }}</p>
            <p class="{{ $teks2 }}">{{ \App\Services\PengaturanService::nilai('nama_universitas') }}</p>
        </div>
    </div>

    {{-- Form --}}
    <div class="flex flex-1 items-center justify-center px-6 py-12">
        <div class="w-full max-w-md rounded-xl bg-white p-8 shadow-lg">
            <h2 class="text-xl font-semibold text-[color:var(--tema-utama)]">Masuk ke Akun</h2>
            <p class="mt-1 text-sm text-slate-500">Gunakan NIM (mahasiswa), NIDN (dosen), atau username admin.</p>

            @if (session('status'))
                <div class="mt-4 rounded-lg border border-emerald-300 bg-emerald-50 p-3 text-sm text-emerald-900">{{ session('status') }}</div>
            @endif

            <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-5">
                @csrf

                <div>
                    <label for="username" class="block text-sm font-medium text-slate-700">NIM / NIDN / Username</label>
                    <input id="username" name="username" type="text" value="{{ old('username') }}" required autofocus
                           autocomplete="username"
                           class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-[color:var(--tema-utama)] focus:outline-none focus:ring-2 focus:ring-[color:color-mix(in_srgb,var(--tema-utama)_30%,transparent)]">
                    @error('username')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="password" class="block text-sm font-medium text-slate-700">Password</label>
                    <input id="password" name="password" type="password" required autocomplete="current-password"
                           class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 focus:border-[color:var(--tema-utama)] focus:outline-none focus:ring-2 focus:ring-[color:color-mix(in_srgb,var(--tema-utama)_30%,transparent)]">
                    @error('password')
                        <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                    @enderror
                </div>

                <label class="flex items-center gap-2 text-sm text-slate-600">
                    <input type="checkbox" name="remember" class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                    Ingat saya
                </label>

                <button type="submit"
                        class="w-full rounded-lg bg-[color:var(--tema-utama)] px-4 py-2.5 font-semibold text-white transition hover:bg-[#0d336f]
                               focus:outline-none focus:ring-2 focus:ring-[color:var(--tema-aksen)] focus:ring-offset-2">
                    Masuk
                </button>
            </form>

            <p class="mt-6 text-center text-sm"><a href="{{ route('password.request') }}" class="text-[color:var(--tema-utama)] hover:underline">Lupa password?</a></p>
            <p class="mt-1 text-center text-xs text-slate-400">Akun tanpa email terdaftar: hubungi administrator program studi.</p>
        </div>
    </div>
</div>
</body>
</html>
