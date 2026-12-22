<x-app-layout>
    <x-slot name="title">Detail Mahasiswa</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item->nama }}</h1>
            <div class="flex gap-2">
                <x-ui.tombol :href="route('admin.mahasiswa.edit', $item)">Ubah</x-ui.tombol>
                <x-ui.tombol :href="route('admin.mahasiswa.index')" varian="garis">Kembali</x-ui.tombol>
            </div>
        </div>
    </x-slot>

    <dl class="max-w-3xl space-y-3 rounded-xl bg-white p-6 text-sm shadow-sm">
        <div class="flex justify-between gap-4"><dt class="text-slate-500">NIM</dt><dd class="font-medium">{{ $item->nim }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Jenis kelamin</dt><dd>{{ $item->jenis_kelamin ? ($opsiJenisKelamin[$item->jenis_kelamin] ?? $item->jenis_kelamin) : '-' }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Kelas utama</dt>
            <dd>{{ $item->kelas ? $item->kelas->semester->tahunAkademik->nama_lengkap.', semester '.$item->kelas->semester->angka.', kelas '.$item->kelas->kode : '-' }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Kelas tambahan</dt>
            <dd>{{ $item->kelasTambahan->isEmpty() ? '-' : $item->kelasTambahan->map(fn ($k) => 'Sem '.$k->semester->angka.' - '.$k->kode)->implode(', ') }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Agama</dt><dd>{{ $item->agama ? ($opsiAgama[$item->agama] ?? $item->agama) : '-' }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Angkatan</dt><dd>{{ $item->angkatan ?? '-' }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Akun login</dt>
            <dd>{{ $item->user ? $item->user->username . ($item->user->is_aktif ? ' (aktif)' : ' (nonaktif)') : 'Belum ada' }}</dd></div>
    </dl>

    @include('admin.mahasiswa._riwayat-kelas')
</x-app-layout>
