<x-app-layout>
    <x-slot name="title">Ketersediaan</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Ketersediaan Dosen dan Ruangan</h1></x-slot>

    <div class="mb-4 flex gap-2">
        <x-ui.tombol :href="route('admin.ketersediaan.index', ['jenis' => 'dosen'])" :varian="$jenis === 'dosen' ? 'utama' : 'garis'">Dosen</x-ui.tombol>
        <x-ui.tombol :href="route('admin.ketersediaan.index', ['jenis' => 'ruangan'])" :varian="$jenis === 'ruangan' ? 'utama' : 'garis'">Ruangan</x-ui.tombol>
    </div>

    <p class="mb-4 text-sm text-slate-600">
        @if ($jenis === 'dosen')
            Secara bawaan dosen dianggap bisa mengajar kapan saja. Tambahkan waktu <em>tidak bisa</em> (dipatuhi mutlak oleh penjadwalan) atau <em>preferensi</em> (diusahakan, bukan wajib).
        @else
            Secara bawaan ruangan tersedia kapan saja. Tambahkan waktu ruangan tidak tersedia (misalnya perbaikan atau dipakai kegiatan lain).
        @endif
    </p>

    <form method="POST" action="{{ route('admin.ketersediaan.store') }}" class="mb-6 grid gap-3 rounded-xl bg-white p-5 shadow-sm sm:grid-cols-2 lg:grid-cols-6">
        @csrf
        <input type="hidden" name="jenis" value="{{ $jenis }}">
        @if ($jenis === 'dosen')
            <x-ui.select name="dosen_id" label="Dosen" :options="$dosen" placeholder="Pilih dosen" required class="lg:col-span-2" />
        @else
            <x-ui.select name="ruangan_id" label="Ruangan" :options="$ruangan" placeholder="Pilih ruangan" required class="lg:col-span-2" />
        @endif
        <x-ui.select name="hari" label="Hari" :options="\App\Models\Jadwal::HARI" placeholder="Pilih hari" required />
        <x-ui.field name="jam_mulai" label="Mulai" type="time" required />
        <x-ui.field name="jam_selesai" label="Selesai" type="time" required />
        @if ($jenis === 'dosen')
            <x-ui.select name="tipe" label="Jenis" :options="['tidak_bisa' => 'Tidak bisa', 'preferensi' => 'Preferensi']" selected="tidak_bisa" required />
        @endif
        <x-ui.field name="keterangan" label="Keterangan" class="sm:col-span-2 lg:col-span-4" />
        <div class="flex items-end"><x-ui.tombol type="submit" varian="emas">Tambah</x-ui.tombol></div>
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Belum ada data ketersediaan." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">{{ $jenis === 'dosen' ? 'Dosen' : 'Ruangan' }}</th><th class="px-4 py-3">Hari</th><th class="px-4 py-3">Waktu</th>
                        @if ($jenis === 'dosen')<th class="px-4 py-3">Jenis</th>@endif
                        <th class="px-4 py-3">Keterangan</th><th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $k)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium">{{ $jenis === 'dosen' ? $k->dosen->nama_lengkap : $k->ruangan->kode . ' - ' . $k->ruangan->nama }}</td>
                            <td class="px-4 py-3">{{ \App\Models\Jadwal::HARI[$k->hari] ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ substr($k->jam_mulai, 0, 5) }}-{{ substr($k->jam_selesai, 0, 5) }}</td>
                            @if ($jenis === 'dosen')
                                <td class="px-4 py-3"><x-ui.badge :warna="$k->tipe === 'tidak_bisa' ? 'merah' : 'biru'">{{ $k->tipe === 'tidak_bisa' ? 'Tidak bisa' : 'Preferensi' }}</x-ui.badge></td>
                            @endif
                            <td class="px-4 py-3 text-slate-600">{{ $k->keterangan ?? '-' }}</td>
                            <td class="px-4 py-3 text-right"><x-ui.hapus :action="route('admin.ketersediaan.destroy', [$jenis, $k->id])" pesan="Hapus data ketersediaan ini?" /></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
