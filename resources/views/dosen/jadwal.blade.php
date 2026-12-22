<x-app-layout>
    <x-slot name="title">Jadwal Mengajar</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Jadwal Mengajar</h1>
            <p class="text-sm text-slate-500">Periode: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta?->nama_lengkap ?? 'belum diatur' }}</span></p>
        </div>
    </x-slot>

    @if (! $dosen)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">Akun Anda belum ditautkan ke data dosen. Silakan hubungi administrator program studi.</div>
    @else
        @if (isset($periodeAktif) && $periodeAktif && $ta && $ta->id !== $periodeAktif->id)
            <div class="mb-4 rounded-xl border border-slate-300 bg-slate-50 p-4 text-sm text-slate-700">
                Anda sedang melihat <strong>riwayat</strong> periode {{ $ta->nama_lengkap }}. Ini hanya untuk dilihat; periode aktif saat ini adalah {{ $periodeAktif->nama_lengkap }}.
            </div>
        @endif

        <p class="mb-4 text-sm text-slate-600">{{ $dosen->nama_lengkap }} &middot; {{ $ringkasan['sesi'] }} sesi, {{ $ringkasan['sks'] }} SKS per pekan. Hanya jadwal yang sudah dipublikasikan yang ditampilkan.</p>

        <form method="GET" class="mb-4 flex flex-wrap gap-2">
            @if (isset($opsiPeriode) && count($opsiPeriode) > 1)
                <x-ui.filter-select name="periode" :options="$opsiPeriode" :selected="$ta?->id" placeholder="Periode aktif" />
            @endif
            <x-ui.filter-select name="hari" :options="\App\Models\Jadwal::HARI" placeholder="Semua hari" />
            <x-ui.tombol type="submit" varian="garis">Terapkan</x-ui.tombol>
            <x-ui.tombol :href="route($rute ?? 'dosen.jadwal.index')" varian="garis">Reset</x-ui.tombol>
        </form>

        @if (count($kelompok) === 0)
            <x-ui.kosong pesan="Belum ada jadwal mengajar yang dipublikasikan." />
        @else
            <x-jadwal.agenda :kelompok="$kelompok" kolom="kelas" :hari-ini="$hariIni" />
        @endif
    @endif
</x-app-layout>
