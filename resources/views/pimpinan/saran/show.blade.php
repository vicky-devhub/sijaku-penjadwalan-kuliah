<x-app-layout>
    <x-slot name="title">Saran</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Saran Saya</h1>
            <x-ui.tombol :href="route('pimpinan.saran.index')" varian="garis">Kembali</x-ui.tombol>
        </div>
    </x-slot>

    <x-saran.rincian :saran="$saran" />
</x-app-layout>
