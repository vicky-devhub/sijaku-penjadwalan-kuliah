<x-app-layout>
    <x-slot name="title">Detail Mata Kuliah</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item->nama }}</h1>
            <div class="flex gap-2">
                <x-ui.tombol :href="route('admin.mata-kuliah.edit', $item)">Ubah</x-ui.tombol>
                <x-ui.tombol :href="route('admin.mata-kuliah.index')" varian="garis">Kembali</x-ui.tombol>
            </div>
        </div>
    </x-slot>

    <dl class="max-w-3xl space-y-3 rounded-xl bg-white p-6 text-sm shadow-sm">
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Kode</dt><dd>{{ $item->kode ?? '-' }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">SKS</dt><dd>{{ $item->sks }} ({{ $item->sks * 50 }} menit per pertemuan)</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Jenis ruangan</dt><dd>{{ $item->jenis_ruangan === 'lab' ? 'Laboratorium' : 'Ruang kelas' }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Khusus agama</dt><dd>{{ $item->agama_khusus ? ucfirst($item->agama_khusus) : '-' }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Wajib</dt><dd>{{ $item->wajib ? 'Ya' : 'Tidak' }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Verifikasi</dt><dd><x-ui.verifikasi :status="$item->status_verifikasi" /></dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Penugasan</dt><dd>{{ $item->penugasan_count }}</dd></div>
        <div class="flex justify-between gap-4"><dt class="text-slate-500">Sesi jadwal</dt><dd>{{ $item->jadwal_count }}</dd></div>
        @if ($item->catatan)
            <div><dt class="text-slate-500">Catatan</dt><dd class="mt-1 whitespace-pre-line">{{ $item->catatan }}</dd></div>
        @endif
    </dl>
</x-app-layout>
