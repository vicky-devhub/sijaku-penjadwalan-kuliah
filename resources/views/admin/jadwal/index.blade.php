<x-app-layout>
    <x-slot name="title">Jadwal Manual</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Jadwal Manual</h1>
            <div class="flex gap-2">
                <x-ui.tombol :href="route('admin.kalender.index')" varian="garis">Kalender</x-ui.tombol>
                <x-ui.tombol :href="route('admin.jadwal.create')">Tambah Jadwal</x-ui.tombol>
            </div>
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari mata kuliah..."
               class="w-48 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="tahun_akademik_id" :options="$opsiTa" placeholder="Semua periode" :selected="$idTa" />
        <x-ui.filter-select name="semester" :options="$opsiSemester" placeholder="Semua semester" />
        <x-ui.filter-select name="hari" :options="\App\Models\Jadwal::HARI" placeholder="Semua hari" />
        <x-ui.filter-select name="dosen_id" :options="$opsiDosen" placeholder="Semua dosen" class="max-w-[14rem]" />
        <x-ui.filter-select name="ruangan_id" :options="$opsiRuangan" placeholder="Semua ruangan" />
        <x-ui.filter-select name="status" :options="\App\Models\Jadwal::STATUS" placeholder="Semua status" />
        <x-ui.tombol type="submit" varian="garis">Terapkan</x-ui.tombol>
        <x-ui.tombol :href="route('admin.jadwal.index')" varian="garis">Reset</x-ui.tombol>
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Belum ada jadwal. Buat penugasan terlebih dahulu, lalu klik Jadwalkan." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Hari</th><th class="px-4 py-3">Jam</th><th class="px-4 py-3">Mata Kuliah</th><th class="px-4 py-3">Dosen</th><th class="px-4 py-3">Kelas</th><th class="px-4 py-3">Ruang</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $j)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3">{{ $j->nama_hari }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ substr($j->jam_mulai, 0, 5) }}-{{ substr($j->jam_selesai, 0, 5) }}</td>
                            <td class="px-4 py-3 font-medium">{{ $j->mataKuliah->nama }}</td>
                            <td class="px-4 py-3">{{ $j->dosen?->nama_lengkap ?? '-' }}</td>
                            <td class="px-4 py-3">{{ $j->kelas->sortBy('kode')->pluck('kode')->implode(', ') }}</td>
                            <td class="px-4 py-3">{{ $j->ruangan?->kode ?? '-' }}</td>
                            <td class="px-4 py-3">
                                @php $warnaStatus = match ($j->status) { 'published' => 'hijau', 'approved' => 'biru', 'under_review' => 'kuning', default => 'abu' }; @endphp
                                <x-ui.badge :warna="$warnaStatus">{{ $j->label_status }}</x-ui.badge>
                                @if ($j->is_terkunci)<x-ui.badge warna="merah">Terkunci</x-ui.badge>@endif
                                @if ($j->pengajuan_id)<x-ui.badge warna="kuning">Diajukan</x-ui.badge>@endif
                            </td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                @php
                                    // Approved hanya lewat pengajuan ke Ketua Program Studi; jadwal yang sedang diajukan tidak diubah satu per satu
                                    $langkah = $j->pengajuan_id ? [] : array_values(array_diff(\App\Services\JadwalManualService::ALUR[$j->status] ?? [], ['approved']));
                                @endphp
                                @foreach ($langkah as $baru)
                                    <form method="POST" action="{{ route('admin.jadwal.status', $j) }}" class="inline"
                                          data-konfirmasi="Ubah status menjadi {{ \App\Models\Jadwal::STATUS[$baru] }}?">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="status" value="{{ $baru }}">
                                        <button class="text-sm font-medium text-slate-600 hover:underline">&rarr; {{ \App\Models\Jadwal::STATUS[$baru] }}</button>
                                    </form>
                                @endforeach
                                <form method="POST" action="{{ route('admin.jadwal.kunci', $j) }}" class="inline">
                                    @csrf @method('PATCH')
                                    <button class="text-sm font-medium text-slate-600 hover:underline">{{ $j->is_terkunci ? 'Buka kunci' : 'Kunci' }}</button>
                                </form>
                                @if (! $j->is_terkunci && ! $j->pengajuan_id && in_array($j->status, \App\Services\JadwalManualService::BISA_DIUBAH, true))
                                    <a href="{{ route('admin.jadwal.edit', $j) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                    <x-ui.hapus :action="route('admin.jadwal.destroy', $j)" :pesan="'Hapus jadwal '.$j->mataKuliah->nama.'?'" />
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
