<x-app-layout>
    <x-slot name="title">Akun Pimpinan</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Akun Pimpinan</h1>
            <x-ui.tombol :href="route('admin.pimpinan.create')">Tambah Akun</x-ui.tombol>
        </div>
    </x-slot>

    <p class="mb-4 max-w-3xl text-sm text-slate-500">
        Akun untuk Wakil Rektor Bidang Akademik dan Dekan. Pimpinan dapat melihat Rekap SKS Dosen, Jadwal Dosen, dan Kalender Jadwal, serta mengirim saran kepada admin. Pimpinan tidak dapat mengubah data apa pun.
    </p>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama, username, atau jabatan..."
               class="w-64 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="aktif" :options="['1' => 'Aktif', '0' => 'Nonaktif']" placeholder="Semua status" />
        <x-ui.tombol type="submit" varian="garis">Cari</x-ui.tombol>
        @if (request()->hasAny(['q', 'aktif']))
            <x-ui.tombol :href="route('admin.pimpinan.index')" varian="garis">Reset</x-ui.tombol>
        @endif
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Belum ada akun pimpinan." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Jabatan</th><th class="px-4 py-3">Username</th><th class="px-4 py-3">Data dosen</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $a)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium">{{ $a->name }}</td>
                            <td class="px-4 py-3">{{ $a->jabatan ?: '-' }}</td>
                            <td class="px-4 py-3">{{ $a->username }}</td>
                            <td class="px-4 py-3">{{ $a->dosen ? trim($a->dosen->nama_lengkap) : '-' }}</td>
                            <td class="px-4 py-3">@if ($a->is_aktif)<x-ui.badge warna="hijau">Aktif</x-ui.badge>@else<x-ui.badge>Nonaktif</x-ui.badge>@endif</td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                <a href="{{ route('admin.pimpinan.edit', $a) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.pimpinan.destroy', $a)" :pesan="'Hapus akun '.$a->name.'?'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
