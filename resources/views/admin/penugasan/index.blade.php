<x-app-layout>
    <x-slot name="title">Penugasan</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Penugasan Mata Kuliah</h1>
            <x-ui.tombol :href="route('admin.penugasan.create')">Tambah Penugasan</x-ui.tombol>
        </div>
    </x-slot>

    <p class="mb-4 text-sm text-slate-600">Penugasan memasangkan satu mata kuliah, satu dosen, dan satu atau beberapa kelas. Penugasan inilah yang kemudian dijadwalkan.</p>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari mata kuliah atau label..."
               class="w-56 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="tahun_akademik_id" :options="$opsiTa" placeholder="Semua tahun akademik" :selected="$idTa" />
        <x-ui.filter-select name="semester" :options="$opsiSemester" placeholder="Semua semester" />
        <x-ui.filter-select name="dosen_id" :options="$opsiDosen" placeholder="Semua dosen" class="max-w-[14rem]" />
        <x-ui.filter-select name="jadwal" :options="['belum' => 'Belum dijadwalkan', 'sudah' => 'Sudah dijadwalkan']" placeholder="Semua status jadwal" />
        <x-ui.filter-select name="status" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" placeholder="Semua verifikasi" />
        <x-ui.tombol type="submit" varian="garis">Terapkan</x-ui.tombol>
        <x-ui.tombol :href="route('admin.penugasan.index')" varian="garis">Reset</x-ui.tombol>
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Belum ada penugasan yang cocok. Klik Tambah Penugasan untuk membuat yang pertama." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Mata Kuliah</th><th class="px-4 py-3">SKS</th><th class="px-4 py-3">Dosen</th><th class="px-4 py-3">Kelas</th><th class="px-4 py-3">Jadwal</th><th class="px-4 py-3">Verifikasi</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $p)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium">{{ $p->mataKuliah->nama }}@if ($p->label)<span class="block text-xs font-normal text-slate-500">{{ $p->label }}</span>@endif</td>
                            <td class="px-4 py-3">{{ $p->sks_efektif }}</td>
                            <td class="px-4 py-3">{{ $p->dosen?->nama_lengkap ?? '-' }}</td>
                            <td class="px-4 py-3">{{ $p->kelas->sortBy('kode')->pluck('kode')->implode(', ') }}</td>
                            <td class="px-4 py-3">
                                @if ($p->jadwal_resmi_count > 0)<x-ui.badge warna="hijau">Terjadwal</x-ui.badge>
                                @else<x-ui.badge warna="kuning">Belum</x-ui.badge>@endif
                            </td>
                            <td class="px-4 py-3"><x-ui.verifikasi :status="$p->status_verifikasi" /></td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                @if ($p->jadwal_resmi_count === 0)
                                    <a href="{{ route('admin.jadwal.create', ['penugasan_id' => $p->id]) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Jadwalkan</a>
                                @endif
                                @if ($p->status_verifikasi !== 'terverifikasi')
                                    <form method="POST" action="{{ route('admin.penugasan.verifikasi', $p) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <button class="text-sm font-medium text-green-700 hover:underline">Verifikasi</button>
                                    </form>
                                @endif
                                <a href="{{ route('admin.penugasan.edit', $p) }}" class="text-sm font-medium text-slate-600 hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.penugasan.destroy', $p)" :pesan="'Hapus penugasan '.$p->mataKuliah->nama.'?'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
