<x-app-layout>
    <x-slot name="title">Data Kelas</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Data Kelas</h1>
            <x-ui.tombol :href="route('admin.kelas.create')">Tambah Kelas</x-ui.tombol>
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari kode atau nama kelas..."
               class="w-56 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="tahun_akademik_id" :options="$opsiTa" placeholder="Semua tahun akademik" :selected="$idTa" />
        <x-ui.filter-select name="semester" :options="$opsiSemester" placeholder="Semua semester" />
        <x-ui.filter-select name="tipe" :options="['reguler' => 'Reguler', 'konsentrasi' => 'Konsentrasi', 'gabungan' => 'Gabungan']" placeholder="Semua tipe" />
        <x-ui.filter-select name="status" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" placeholder="Semua verifikasi" />
        <x-ui.tombol type="submit" varian="garis">Terapkan</x-ui.tombol>
        <x-ui.tombol :href="route('admin.kelas.index')" varian="garis">Reset</x-ui.tombol>
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Tidak ada kelas yang cocok dengan filter." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Periode</th><th class="px-4 py-3">Sem</th><th class="px-4 py-3">Kode</th><th class="px-4 py-3">Tipe</th><th class="px-4 py-3">Mhs</th><th class="px-4 py-3">Ruang Tetap</th><th class="px-4 py-3">Verifikasi</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $k)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 text-slate-500">{{ $k->semester->tahunAkademik->nama_lengkap }}</td>
                            <td class="px-4 py-3">{{ $k->semester->angka }}</td>
                            <td class="px-4 py-3 font-medium">{{ $k->kode }}</td>
                            <td class="px-4 py-3">{{ ucfirst($k->tipe) }}@if ($k->konsentrasi) <span class="text-slate-500">&middot; {{ $k->konsentrasi }}</span>@endif</td>
                            <td class="px-4 py-3">{{ $k->mahasiswa_count }}</td>
                            <td class="px-4 py-3">{{ $k->ruangTetap?->kode ?? '-' }}</td>
                            <td class="px-4 py-3"><x-ui.verifikasi :status="$k->status_verifikasi" /></td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                @if ($k->status_verifikasi !== 'terverifikasi')
                                    <form method="POST" action="{{ route('admin.kelas.verifikasi', $k) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <button class="text-sm font-medium text-green-700 hover:underline">Verifikasi</button>
                                    </form>
                                @endif
                                <a href="{{ route('admin.kelas.show', $k) }}" class="text-sm font-medium text-slate-600 hover:underline">Detail</a>
                                <a href="{{ route('admin.kelas.edit', $k) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.kelas.destroy', $k)" :pesan="'Hapus kelas '.$k->kode.'?'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
