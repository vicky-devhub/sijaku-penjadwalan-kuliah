@props(['daftar', 'ringkas' => false])
@php
    $jenis = [
        'perubahan_jadwal' => ['Perubahan Jadwal', 'kuning'], 'perubahan_ruangan' => ['Perubahan Ruangan', 'kuning'],
        'perubahan_dosen' => ['Perubahan Dosen', 'kuning'], 'pembatalan' => ['Pembatalan', 'merah'], 'informasi' => ['Informasi', 'biru'],
    ];
@endphp
<div class="space-y-3">
    @foreach ($daftar as $p)
        @php [$labelJenis, $warnaJenis] = $jenis[$p->jenis] ?? ['Informasi', 'biru']; @endphp
        <article class="rounded-xl bg-white p-4 shadow-sm">
            <div class="mb-1 flex flex-wrap items-center gap-2">
                <x-ui.badge :warna="$warnaJenis">{{ $labelJenis }}</x-ui.badge>
                <span class="text-xs text-slate-500">{{ $p->dipublikasikan_pada?->translatedFormat('d F Y, H:i') }}</span>
            </div>
            <h3 class="text-sm font-semibold text-[color:var(--tema-utama)]">{{ $p->judul }}</h3>
            <p class="mt-1 whitespace-pre-line text-sm text-slate-700">{{ $ringkas ? \Illuminate\Support\Str::limit($p->isi, 140) : $p->isi }}</p>
        </article>
    @endforeach
</div>
