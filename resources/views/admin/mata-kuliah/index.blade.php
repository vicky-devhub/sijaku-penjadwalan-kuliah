<x-app-layout>
    <x-slot name="title">Data Mata Kuliah</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Data Mata Kuliah</h1>
            <x-ui.tombol :href="route('admin.mata-kuliah.create')">Tambah Mata Kuliah</x-ui.tombol>
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama atau kode..."
               class="w-56 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="sks" :options="[1 => '1 SKS', 2 => '2 SKS', 3 => '3 SKS', 4 => '4 SKS']" placeholder="Semua SKS" />
        <x-ui.filter-select name="jenis" :options="['kelas' => 'Ruang kelas', 'lab' => 'Laboratorium']" placeholder="Semua jenis ruang" />
        <x-ui.filter-select name="agama" :options="['islam' => 'Islam', 'protestan' => 'Protestan', 'katolik' => 'Katolik', 'hindu' => 'Hindu']" placeholder="Semua agama khusus" />
        <x-ui.filter-select name="status" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" placeholder="Semua verifikasi" />
        <x-ui.tombol type="submit" varian="garis">Cari</x-ui.tombol>
        @if (request()->hasAny(['q', 'sks', 'jenis', 'agama', 'status']))
            <x-ui.tombol :href="route('admin.mata-kuliah.index')" varian="garis">Reset</x-ui.tombol>
        @endif
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Tidak ada mata kuliah yang cocok." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Mata Kuliah</th><th class="px-4 py-3">SKS</th><th class="px-4 py-3">Ruang</th><th class="px-4 py-3">Agama</th><th class="px-4 py-3">Verifikasi</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $m)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 text-slate-500">{{ $m->kode ?? '-' }}</td>
                            <td class="px-4 py-3 font-medium">{{ $m->nama }}</td>
                            <td class="px-4 py-3">{{ $m->sks }}</td>
                            <td class="px-4 py-3">{{ $m->jenis_ruangan === 'lab' ? 'Lab' : 'Kelas' }}</td>
                            <td class="px-4 py-3">{{ $m->agama_khusus ? ucfirst($m->agama_khusus) : '-' }}</td>
                            <td class="px-4 py-3"><x-ui.verifikasi :status="$m->status_verifikasi" /></td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                @if ($m->status_verifikasi !== 'terverifikasi')
                                    <form method="POST" action="{{ route('admin.mata-kuliah.verifikasi', $m) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <button class="text-sm font-medium text-green-700 hover:underline">Verifikasi</button>
                                    </form>
                                @endif
                                <a href="{{ route('admin.mata-kuliah.show', $m) }}" class="text-sm font-medium text-slate-600 hover:underline">Detail</a>
                                <a href="{{ route('admin.mata-kuliah.edit', $m) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.mata-kuliah.destroy', $m)" :pesan="'Hapus mata kuliah '.$m->nama.'?'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
