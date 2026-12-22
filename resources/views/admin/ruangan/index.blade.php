<x-app-layout>
    <x-slot name="title">Data Ruangan</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Data Ruangan</h1>
            <x-ui.tombol :href="route('admin.ruangan.create')">Tambah Ruangan</x-ui.tombol>
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama..."
               class="w-56 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="jenis" :options="['kelas' => 'Ruang kelas', 'lab' => 'Laboratorium']" placeholder="Semua jenis" />
        <x-ui.filter-select name="aktif" :options="['1' => 'Aktif', '0' => 'Nonaktif']" placeholder="Semua status pakai" />
        <x-ui.filter-select name="status" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" placeholder="Semua verifikasi" />
        <x-ui.tombol type="submit" varian="garis">Cari</x-ui.tombol>
        @if (request()->hasAny(['q', 'jenis', 'aktif', 'status']))
            <x-ui.tombol :href="route('admin.ruangan.index')" varian="garis">Reset</x-ui.tombol>
        @endif
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Tidak ada ruangan yang cocok." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Kapasitas</th><th class="px-4 py-3">Pakai</th><th class="px-4 py-3">Verifikasi</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $r)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium">{{ $r->kode }}</td>
                            <td class="px-4 py-3">{{ $r->nama }}</td>
                            <td class="px-4 py-3">{{ $r->jenis === 'lab' ? 'Laboratorium' : 'Ruang kelas' }}</td>
                            <td class="px-4 py-3">{{ $r->kapasitas ?? '-' }}</td>
                            <td class="px-4 py-3">@if ($r->is_aktif)<x-ui.badge warna="hijau">Aktif</x-ui.badge>@else<x-ui.badge>Nonaktif</x-ui.badge>@endif</td>
                            <td class="px-4 py-3"><x-ui.verifikasi :status="$r->status_verifikasi" /></td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                @if ($r->status_verifikasi !== 'terverifikasi')
                                    <form method="POST" action="{{ route('admin.ruangan.verifikasi', $r) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <button class="text-sm font-medium text-green-700 hover:underline">Verifikasi</button>
                                    </form>
                                @endif
                                <a href="{{ route('admin.ruangan.show', $r) }}" class="text-sm font-medium text-slate-600 hover:underline">Detail</a>
                                <a href="{{ route('admin.ruangan.edit', $r) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.ruangan.destroy', $r)" :pesan="'Hapus ruangan '.$r->kode.'?'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
