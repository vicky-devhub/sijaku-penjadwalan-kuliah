<x-app-layout>
    <x-slot name="title">{{ $judulHalaman }}</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $judulHalaman }}</h1>
            @if ($jumlahBaru > 0)<x-ui.badge warna="kuning">{{ $jumlahBaru }} saran baru</x-ui.badge>@endif
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari judul atau pengirim..."
               class="w-64 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="status" :options="\App\Models\Saran::STATUS" placeholder="Semua status" />
        <x-ui.filter-select name="kategori" :options="\App\Models\Saran::KATEGORI" placeholder="Semua kategori" />
        <x-ui.tombol type="submit" varian="garis">Cari</x-ui.tombol>
        @if (request()->hasAny(['q', 'status', 'kategori']))
            <x-ui.tombol :href="route($awalan . '.index')" varian="garis">Reset</x-ui.tombol>
        @endif
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Belum ada saran yang cocok." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Pengirim</th><th class="px-4 py-3">Judul</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Balasan</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $s)
                        <tr class="hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $s->created_at->translatedFormat('d M Y') }}</td>
                            <td class="px-4 py-3">{{ $s->nama_pengirim }}@if ($s->jabatan_pengirim)<span class="block text-xs text-slate-500">{{ $s->jabatan_pengirim }}</span>@endif</td>
                            <td class="px-4 py-3 {{ $s->status === 'baru' ? 'font-semibold' : 'font-medium' }}"><a href="{{ route($awalan . '.show', $s) }}" class="hover:underline">{{ $s->judul }}</a></td>
                            <td class="px-4 py-3 text-slate-600">{{ $s->label_kategori }}</td>
                            <td class="px-4 py-3"><x-ui.badge :warna="$s->warna_status">{{ $s->label_status }}</x-ui.badge></td>
                            <td class="px-4 py-3 text-right">{{ $s->balasan_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
