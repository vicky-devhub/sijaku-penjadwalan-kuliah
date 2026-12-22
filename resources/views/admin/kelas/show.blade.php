<x-app-layout>
    <x-slot name="title">Detail Kelas</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Kelas {{ $item->kode }}</h1>
            <div class="flex gap-2">
                <x-ui.tombol :href="route('admin.kelas.edit', $item)">Ubah</x-ui.tombol>
                <x-ui.tombol :href="route('admin.kelas.index')" varian="garis">Kembali</x-ui.tombol>
            </div>
        </div>
    </x-slot>

    <div class="max-w-3xl space-y-4">
        <dl class="space-y-3 rounded-xl bg-white p-6 text-sm shadow-sm">
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Nama</dt><dd class="font-medium">{{ $item->nama }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Periode</dt><dd>{{ $item->semester->tahunAkademik->nama_lengkap }}, semester {{ $item->semester->angka }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Tipe</dt><dd>{{ ucfirst($item->tipe) }}{{ $item->konsentrasi ? ' - '.$item->konsentrasi : '' }}{{ $item->kelompok ? ' - kelompok '.$item->kelompok : '' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Ruang tetap</dt><dd>{{ $item->ruangTetap?->kode ?? '-' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Mahasiswa terdaftar</dt><dd>{{ $item->mahasiswa_count }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Penugasan</dt><dd>{{ $item->penugasan_count }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Sesi jadwal</dt><dd>{{ $item->jadwal_count }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Verifikasi</dt><dd><x-ui.verifikasi :status="$item->status_verifikasi" /></dd></div>
            @if ($item->catatan)
                <div><dt class="text-slate-500">Catatan</dt><dd class="mt-1 whitespace-pre-line">{{ $item->catatan }}</dd></div>
            @endif
        </dl>

        <div class="rounded-xl bg-white p-6 text-sm shadow-sm">
            <h2 class="font-semibold text-[color:var(--tema-utama)]">Mahasiswa kelas ini</h2>
            @forelse ($mahasiswa as $m)
                <p class="mt-2"><a href="{{ route('admin.mahasiswa.show', $m) }}" class="hover:underline">{{ $m->nim }} - {{ $m->nama }}</a></p>
            @empty
                <p class="mt-2 text-slate-500">Belum ada mahasiswa di kelas ini.</p>
            @endforelse
        </div>
    </div>
</x-app-layout>
