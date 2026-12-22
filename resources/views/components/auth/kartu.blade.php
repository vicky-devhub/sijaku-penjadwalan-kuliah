@props(['judul', 'subjudul' => null])
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $judul }} | {{ \App\Services\PengaturanService::nilai('nama_singkat_aplikasi') }} {{ \App\Services\PengaturanService::nilai('nama_prodi') }} {{ \App\Services\PengaturanService::nilai('singkatan_institusi') }}</title>
    @include('layouts.tema')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 antialiased">
<div class="flex min-h-screen items-center justify-center px-6 py-12">
    <div class="w-full max-w-md rounded-xl bg-white p-8 shadow-lg">
        <h2 class="text-xl font-semibold text-[color:var(--tema-utama)]">{{ $judul }}</h2>
        @if ($subjudul)<p class="mt-1 text-sm text-slate-500">{{ $subjudul }}</p>@endif
        {{ $slot }}
    </div>
</div>
</body>
</html>
