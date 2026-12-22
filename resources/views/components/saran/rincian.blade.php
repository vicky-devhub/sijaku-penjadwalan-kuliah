@props(['saran'])
<div class="max-w-3xl space-y-4">
    <div class="rounded-xl bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-2">
            <h2 class="text-base font-semibold text-[color:var(--tema-utama)]">{{ $saran->judul }}</h2>
            <x-ui.badge :warna="$saran->warna_status">{{ $saran->label_status }}</x-ui.badge>
        </div>
        <p class="mt-1 text-xs text-slate-500">
            {{ $saran->label_kategori }} &middot; {{ $saran->created_at->translatedFormat('d F Y, H:i') }}
            &middot; Dari {{ $saran->nama_pengirim }}@if ($saran->jabatan_pengirim) ({{ $saran->jabatan_pengirim }})@endif
            &middot; Ditujukan kepada {{ $saran->label_tujuan }}
        </p>
        @if ($saran->dosen || $saran->mataKuliah)
            <p class="mt-2 text-xs text-slate-600">
                Terkait:
                @if ($saran->dosen)<span class="rounded bg-slate-100 px-1.5 py-0.5">Dosen: {{ $saran->dosen->nama_lengkap }}</span>@endif
                @if ($saran->mataKuliah)<span class="rounded bg-slate-100 px-1.5 py-0.5">Mata kuliah: {{ $saran->mataKuliah->nama }}</span>@endif
            </p>
        @endif
        <div class="mt-4 whitespace-pre-line text-sm text-slate-800">{{ $saran->isi }}</div>
    </div>

    <div>
        <h3 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Balasan ({{ $saran->balasan->count() }})</h3>
        @forelse ($saran->balasan as $b)
            <div class="mb-2 rounded-xl border-l-4 border-[color:var(--tema-aksen)] bg-white p-4 shadow-sm">
                <p class="text-xs text-slate-500">{{ $b->nama }} &middot; {{ $b->created_at->translatedFormat('d F Y, H:i') }}</p>
                <div class="mt-1 whitespace-pre-line text-sm text-slate-800">{{ $b->isi }}</div>
            </div>
        @empty
            <p class="rounded-xl bg-white p-4 text-sm text-slate-500 shadow-sm">Belum ada balasan.</p>
        @endforelse
    </div>
</div>
