<x-app-layout>
    <x-slot name="title">Dashboard Pimpinan</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Dashboard Pimpinan</h1>
            <p class="text-sm text-slate-500">Periode aktif: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta?->nama_lengkap ?? 'belum diatur' }}</span></p>
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
        <span class="text-sm text-slate-600">Angka dan daftar di bawah dihitung dari jadwal:</span>
        <x-ui.pilih-tampilan :tampil="$tampil" />
        <x-ui.tombol type="submit" varian="garis">Terapkan</x-ui.tombol>
    </form>
    @if ($belumResmi)<x-ui.banner-belum-resmi />@endif

    <div class="mb-6 rounded-xl border-l-4 border-[color:var(--tema-aksen)] bg-white p-6 shadow-sm">
        <p class="text-sm text-slate-500">Selamat datang,</p>
        <p class="text-xl font-semibold">{{ auth()->user()->name }}</p>
        @if (auth()->user()->jabatan)<p class="text-sm text-slate-500">{{ auth()->user()->jabatan }}</p>@endif
    </div>

    <div class="mb-6 grid gap-3 sm:grid-cols-3">
        @foreach ([['Jadwal (' . strtolower($labelTampil) . ')', $jadwal], ['Dosen yang mengajar', $dosenMengajar], ['Dosen terdaftar', $dosen]] as [$label, $angka])
            <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</p><p class="mt-1 text-2xl font-semibold text-[color:var(--tema-utama)]">{{ $angka }}</p></div>
        @endforeach
    </div>

    @if ($menungguPersetujuan !== null)
        <a href="{{ route('pimpinan.pengajuan.index') }}" class="mb-6 flex items-center justify-between rounded-xl border-l-4 border-[color:var(--tema-aksen)] bg-white p-4 shadow-sm hover:shadow-md">
            <div><p class="text-xs uppercase tracking-wide text-slate-500">Pengajuan jadwal menunggu persetujuan Anda</p><p class="mt-1 text-2xl font-semibold text-[color:var(--tema-utama)]" data-ringkasan="Menunggu persetujuan">{{ $menungguPersetujuan }}</p></div>
            <span class="text-sm font-medium text-[color:var(--tema-utama)]">Tinjau &rarr;</span>
        </a>
    @endif

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([['Beban SKS lebih', $beban['lebih'], 'text-red-700'], ['Beban SKS kurang', $beban['kurang'], 'text-amber-700'], ['Belum terjadwal', $belumTerjadwal->count(), 'text-[color:var(--tema-utama)]']] as [$label, $angka, $warna])
            <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</p><p class="mt-1 text-2xl font-semibold {{ $warna }}" data-ringkasan="{{ $label }}">{{ $angka }}</p></div>
        @endforeach
        @if ($saran)
            <a href="{{ route('pimpinan.saran-masuk.index') }}" class="rounded-xl bg-white p-4 shadow-sm hover:shadow-md"><p class="text-xs uppercase tracking-wide text-slate-500">Saran belum dibaca</p><p class="mt-1 text-2xl font-semibold text-[color:var(--tema-utama)]" data-ringkasan="Saran belum dibaca">{{ $saran['baru'] }}</p></a>
        @endif
    </div>

    <div class="mb-6 grid gap-4 lg:grid-cols-2">
        <div class="rounded-xl bg-white p-4 shadow-sm">
            <div class="mb-2 flex items-center justify-between"><h2 class="text-sm font-semibold text-[color:var(--tema-utama)]">Beban SKS dosen</h2><a href="{{ route('pimpinan.rekap-sks.index') }}" class="text-xs text-[color:var(--tema-utama)] underline">Rekap lengkap</a></div>
            @forelse ($beban['daftarLebih'] as $d)
                <p class="flex justify-between border-b border-slate-100 py-1 text-sm"><span>{{ $d['nama'] }}</span><span class="font-semibold text-red-700">+{{ $d['beban'] }} SKS</span></p>
            @empty
            @endforelse
            @foreach ($beban['daftarKurang'] as $d)
                <p class="flex justify-between border-b border-slate-100 py-1 text-sm"><span>{{ $d['nama'] }}</span><span class="font-semibold text-amber-700">{{ $d['beban'] }} SKS</span></p>
            @endforeach
            @if ($beban['daftarLebih']->isEmpty() && $beban['daftarKurang']->isEmpty())<p class="text-sm text-slate-500">Tidak ada dosen dengan beban lebih atau kurang.</p>@endif
        </div>

        <div class="rounded-xl bg-white p-4 shadow-sm">
            <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Mata kuliah belum terjadwal</h2>
            @forelse ($belumTerjadwal->take(8) as $p)
                <p class="border-b border-slate-100 py-1 text-sm">{{ $p->mataKuliah->nama }} <span class="text-slate-500">&middot; {{ $p->kelas->sortBy('kode')->pluck('kode')->implode(', ') ?: 'tanpa kelas' }}</span></p>
            @empty
                <p class="text-sm text-slate-500">Semua penugasan sudah terjadwal.</p>
            @endforelse
            @if ($belumTerjadwal->count() > 8)<p class="mt-1 text-xs text-slate-500">dan {{ $belumTerjadwal->count() - 8 }} lainnya.</p>@endif
        </div>
    </div>

    @if ($saran)
        <div class="mb-6 rounded-xl bg-white p-4 shadow-sm">
            <div class="mb-2 flex items-center justify-between"><h2 class="text-sm font-semibold text-[color:var(--tema-utama)]">Saran terbaru untuk Anda</h2><a href="{{ route('pimpinan.saran-masuk.index') }}" class="text-xs text-[color:var(--tema-utama)] underline">Semua saran</a></div>
            @forelse ($saran['terbaru'] as $r)
                <a href="{{ route('pimpinan.saran-masuk.show', $r) }}" class="flex justify-between gap-2 border-b border-slate-100 py-1 text-sm hover:bg-slate-50"><span>{{ $r->judul }} <span class="text-slate-500">&middot; {{ $r->nama_pengirim }}</span></span><span class="text-xs text-slate-500">{{ $r->label_status }}</span></a>
            @empty
                <p class="text-sm text-slate-500">Belum ada saran.</p>
            @endforelse
        </div>
    @endif

    <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Menu untuk Anda</h2>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($menu as $m)
            @if (\Illuminate\Support\Facades\Route::has($m['route']))
                <a href="{{ route($m['route']) }}" class="rounded-xl bg-white p-4 text-sm font-medium text-[color:var(--tema-utama)] shadow-sm transition hover:shadow-md">{{ $m['label'] }}</a>
            @else
                <span class="flex items-center justify-between rounded-xl bg-white/60 p-4 text-sm text-slate-400 shadow-sm">{{ $m['label'] }}<span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] uppercase">Segera</span></span>
            @endif
        @endforeach
    </div>
</x-app-layout>
