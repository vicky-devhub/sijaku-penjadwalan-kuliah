<x-app-layout>
    <x-slot name="title">Data Mahasiswa</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Data Mahasiswa</h1>
            <div class="flex gap-2">
                <x-ui.tombol :href="route('admin.impor-mahasiswa.index')" varian="garis">Impor dari Excel</x-ui.tombol>
                <x-ui.tombol :href="route('admin.mahasiswa.create')">Tambah Mahasiswa</x-ui.tombol>
            </div>
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari NIM atau nama..."
               class="w-56 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="kelas_id" :options="['0' => 'Belum punya kelas'] + $opsiKelas" placeholder="Semua kelas" />
        <x-ui.filter-select name="agama" :options="$opsiAgama" placeholder="Semua agama" />
        <input type="number" name="angkatan" value="{{ request('angkatan') }}" placeholder="Angkatan"
               class="w-28 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.tombol type="submit" varian="garis">Cari</x-ui.tombol>
        @if (request()->hasAny(['q', 'kelas_id', 'agama', 'angkatan']))
            <x-ui.tombol :href="route('admin.mahasiswa.index')" varian="garis">Reset</x-ui.tombol>
        @endif
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Tidak ada mahasiswa yang cocok. Tambahkan satu per satu atau gunakan Impor dari Excel." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">NIM</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Kelas</th><th class="px-4 py-3">Agama</th><th class="px-4 py-3">Angkatan</th><th class="px-4 py-3">Akun</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $m)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium">{{ $m->nim }}</td>
                            <td class="px-4 py-3">{{ $m->nama }}</td>
                            <td class="px-4 py-3">{{ $m->kelas ? 'Sem '.$m->kelas->semester->angka.' - '.$m->kelas->kode : '-' }}</td>
                            <td class="px-4 py-3">{{ $m->agama ? $opsiAgama[$m->agama] ?? $m->agama : '-' }}</td>
                            <td class="px-4 py-3">{{ $m->angkatan ?? '-' }}</td>
                            <td class="px-4 py-3">
                                @if ($m->user)
                                    @if ($m->user->is_aktif)<x-ui.badge warna="hijau">Aktif</x-ui.badge>@else<x-ui.badge warna="merah">Nonaktif</x-ui.badge>@endif
                                @else
                                    <x-ui.badge>Belum ada</x-ui.badge>
                                @endif
                            </td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                <a href="{{ route('admin.mahasiswa.show', $m) }}" class="text-sm font-medium text-slate-600 hover:underline">Detail</a>
                                <a href="{{ route('admin.mahasiswa.edit', $m) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.mahasiswa.destroy', $m)" :pesan="'Hapus mahasiswa '.$m->nama.'? Akun loginnya (jika ada) ikut dihapus.'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
