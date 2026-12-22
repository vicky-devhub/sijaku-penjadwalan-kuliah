<x-app-layout>
    <x-slot name="title">Pengumuman</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Pengumuman</h1>
            <x-ui.tombol :href="route('admin.pengumuman.create')">Buat Pengumuman</x-ui.tombol>
        </div>
    </x-slot>

    @php
        $warnaJenis = ['informasi' => 'biru', 'perubahan_jadwal' => 'kuning', 'perubahan_ruangan' => 'kuning', 'perubahan_dosen' => 'kuning', 'pembatalan' => 'merah'];
    @endphp

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari judul atau isi..."
               class="w-56 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="status" :options="['terbit' => 'Terbit', 'draf' => 'Draf']" placeholder="Semua status" />
        <x-ui.filter-select name="jenis" :options="$opsiJenis" placeholder="Semua jenis" />
        <x-ui.filter-select name="target" :options="$opsiTarget" placeholder="Semua sasaran" />
        <x-ui.tombol type="submit" varian="garis">Cari</x-ui.tombol>
        @if (request()->hasAny(['q', 'status', 'jenis', 'target']))
            <x-ui.tombol :href="route('admin.pengumuman.index')" varian="garis">Reset</x-ui.tombol>
        @endif
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Belum ada pengumuman yang cocok. Klik Buat Pengumuman untuk menambahkan." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Judul</th><th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Sasaran</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Dibuat</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 align-top">
                    @foreach ($daftar as $p)
                        <tr class="hover:bg-slate-50">
                            <td class="max-w-sm px-4 py-3">
                                <div class="font-medium text-slate-800">{{ $p->judul }}</div>
                                <div class="text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($p->isi, 90) }}</div>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3"><x-ui.badge :warna="$warnaJenis[$p->jenis] ?? 'abu'">{{ $opsiJenis[$p->jenis] ?? $p->jenis }}</x-ui.badge></td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ $opsiTarget[$p->target] ?? $p->target }}@if ($p->kelas): {{ $p->kelas->kode }}@endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3">
                                @if ($p->dipublikasikan_pada)
                                    <x-ui.badge warna="hijau">Terbit</x-ui.badge>
                                    <div class="mt-1 text-xs text-slate-500">{{ $p->dipublikasikan_pada->translatedFormat('d M Y, H:i') }}</div>
                                @else
                                    <x-ui.badge>Draf</x-ui.badge>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">
                                {{ $p->created_at?->translatedFormat('d M Y') }}<div>{{ $p->pembuat?->name ?? '-' }}</div>
                            </td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                @if ($p->dipublikasikan_pada)
                                    <form method="POST" action="{{ route('admin.pengumuman.tarik', $p) }}" class="inline" data-konfirmasi="Tarik pengumuman ini menjadi draf? Pengumuman tidak lagi tampil kepada pengguna.">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="text-sm font-medium text-amber-700 hover:underline">Tarik</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.pengumuman.terbitkan', $p) }}" class="inline" data-konfirmasi="Terbitkan pengumuman ini dan kirim notifikasi kepada sasarannya?">
                                        @csrf @method('PATCH')
                                        <button type="submit" class="text-sm font-medium text-green-700 hover:underline">Terbitkan</button>
                                    </form>
                                @endif
                                <a href="{{ route('admin.pengumuman.edit', $p) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.pengumuman.destroy', $p)" :pesan="'Hapus pengumuman ini? Tindakan tidak dapat dibatalkan.'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
