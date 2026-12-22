<x-app-layout>
    <x-slot name="title">Pengumuman</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Pengumuman</h1></x-slot>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Belum ada pengumuman." />
    @else
        <div class="max-w-3xl">
            <x-jadwal.pengumuman :daftar="$daftar" />
            <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
        </div>
    @endif
</x-app-layout>
