<x-app-layout>
    <x-slot name="title">Data Semester</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Data Semester</h1>
            <x-ui.tombol :href="route('admin.semester.create')">Tambah Semester</x-ui.tombol>
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <x-ui.filter-select name="tahun_akademik_id" :options="$opsiTa" placeholder="Semua tahun akademik" :selected="$idTa" />
        <x-ui.tombol type="submit" varian="garis">Terapkan</x-ui.tombol>
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Belum ada semester pada pilihan ini." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Tahun Akademik</th><th class="px-4 py-3">Semester</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Jumlah Kelas</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $s)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3">{{ $s->tahunAkademik->nama_lengkap }}</td>
                            <td class="px-4 py-3">{{ $s->angka }}</td>
                            <td class="px-4 py-3 font-medium">{{ $s->nama }}</td>
                            <td class="px-4 py-3">{{ $s->kelas_count }}</td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                <a href="{{ route('admin.semester.edit', $s) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.semester.destroy', $s)" :pesan="'Hapus '.$s->nama.'?'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
