<x-app-layout>
    <x-slot name="title">Detail Ruangan</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Ruangan {{ $item->kode }}</h1>
            <div class="flex gap-2">
                <x-ui.tombol :href="route('admin.ruangan.edit', $item)">Ubah</x-ui.tombol>
                <x-ui.tombol :href="route('admin.ruangan.index')" varian="garis">Kembali</x-ui.tombol>
            </div>
        </div>
    </x-slot>

    <div class="grid max-w-3xl gap-4 sm:grid-cols-2">
        <dl class="space-y-3 rounded-xl bg-white p-6 text-sm shadow-sm sm:col-span-2">
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Nama</dt><dd class="font-medium">{{ $item->nama }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Jenis</dt><dd>{{ $item->jenis === 'lab' ? 'Laboratorium' : 'Ruang kelas' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Kapasitas</dt><dd>{{ $item->kapasitas ?? '-' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Status</dt><dd>{{ $item->is_aktif ? 'Aktif' : 'Nonaktif' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Verifikasi</dt><dd><x-ui.verifikasi :status="$item->status_verifikasi" /></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Dipakai pada jadwal</dt><dd>{{ $jumlahJadwal }} sesi</dd></div>
        </dl>
        <div class="rounded-xl bg-white p-6 text-sm shadow-sm sm:col-span-2">
            <h2 class="font-semibold text-[color:var(--tema-utama)]">Menjadi ruang tetap untuk kelas</h2>
            @forelse ($kelasTetap as $k)
                <p class="mt-2">{{ $k->kode }} <span class="text-slate-500">({{ $k->semester->tahunAkademik->nama_lengkap }}, semester {{ $k->semester->angka }})</span></p>
            @empty
                <p class="mt-2 text-slate-500">Tidak ada.</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
