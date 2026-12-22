<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? \App\Services\PengaturanService::nilai('nama_singkat_aplikasi') }} | {{ \App\Services\PengaturanService::nilai('nama_prodi') }} {{ \App\Services\PengaturanService::nilai('singkatan_institusi') }}</title>
    @include('layouts.tema')
    <style>[x-cloak]{display:none !important}</style>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-100 text-slate-800 antialiased">
<div x-data="{ sidebarOpen: false }" class="min-h-screen lg:flex">

    {{-- Latar gelap saat sidebar terbuka di layar kecil --}}
    <div x-show="sidebarOpen" x-cloak @click="sidebarOpen = false"
         class="fixed inset-0 z-30 bg-black/50 lg:hidden"></div>

    {{-- Sidebar --}}
    <aside :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'"
           class="fixed inset-y-0 left-0 z-40 w-64 shrink-0 transform bg-[color:var(--tema-utama)] text-white transition-transform duration-200
                  lg:sticky lg:top-0 lg:h-screen lg:translate-x-0">
        @include('layouts.sidebar')
    </aside>

    {{-- Konten --}}
    <div class="flex min-w-0 flex-1 flex-col">

        {{-- Topbar --}}
        <header class="sticky top-0 z-20 flex h-16 items-center justify-between border-b border-slate-200 bg-white px-4 sm:px-6">
            <div class="flex items-center gap-3">
                <button type="button" @click="sidebarOpen = true"
                        class="rounded-md p-2 text-slate-600 hover:bg-slate-100 lg:hidden" aria-label="Buka menu">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                    </svg>
                </button>
                <div class="hidden sm:block">
                    <p class="text-sm font-semibold text-[color:var(--tema-utama)]">Program Studi {{ \App\Services\PengaturanService::nilai('nama_prodi') }}</p>
                    <p class="text-xs text-slate-500">{{ \App\Services\PengaturanService::nilai('nama_fakultas') }} &middot; {{ \App\Services\PengaturanService::nilai('nama_universitas') }}</p>
                </div>
            </div>

            <div class="flex items-center gap-1">
            <x-notifikasi.lonceng />

            {{-- Menu profil --}}
            <div x-data="{ buka: false }" class="relative">
                <button type="button" @click="buka = !buka" @click.outside="buka = false"
                        class="flex items-center gap-3 rounded-lg px-2 py-1.5 hover:bg-slate-100">
                    <span class="flex h-9 w-9 items-center justify-center rounded-full bg-[color:var(--tema-utama)] text-sm font-bold text-[color:var(--tema-aksen)]">
                        {{ strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}
                    </span>
                    <span class="hidden text-left sm:block">
                        <span class="block text-sm font-medium leading-tight">{{ auth()->user()->name }}</span>
                        <span class="block text-xs text-slate-500">{{ auth()->user()->role->label ?? '-' }}</span>
                    </span>
                </button>
                <div x-show="buka" x-cloak x-transition
                     class="absolute right-0 mt-2 w-48 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-lg">
                    <a href="{{ route('profile.edit') }}" class="block px-4 py-2 text-sm hover:bg-slate-50">Profil dan Password</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-red-600 hover:bg-slate-50">Keluar</button>
                    </form>
                </div>
            </div>
            </div>
        </header>

        @isset($header)
            <div class="border-b border-slate-200 bg-white">
                <div class="px-4 py-4 sm:px-6">{{ $header }}</div>
            </div>
        @endisset

        <main class="flex-1 px-4 py-6 sm:px-6">
            {{ $slot }}
        </main>

        <footer class="border-t border-slate-200 bg-white px-4 py-3 text-center text-xs text-slate-500 sm:px-6">
            &copy; {{ date('Y') }} Program Studi {{ \App\Services\PengaturanService::nilai('nama_prodi') }} &middot; {{ \App\Services\PengaturanService::nilai('nama_universitas') }}
        </footer>
    </div>
</div>

{{-- Notifikasi (SweetAlert2) dari flash session --}}
<script>
    document.addEventListener('DOMContentLoaded', () => {
        @if (session('success'))
            Swal.fire({ icon: 'success', title: 'Berhasil', text: @js(session('success')), confirmButtonColor: @js(\App\Services\PengaturanService::warnaUtama()) });
        @elseif (session('status') === 'password-updated')
            Swal.fire({ icon: 'success', title: 'Berhasil', text: 'Password berhasil diperbarui.', confirmButtonColor: @js(\App\Services\PengaturanService::warnaUtama()) });
        @endif
        @if (session('error'))
            Swal.fire({ icon: 'error', title: 'Gagal', text: @js(session('error')), confirmButtonColor: @js(\App\Services\PengaturanService::warnaUtama()) });
        @endif
    });
</script>
</body>
</html>
