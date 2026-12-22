@props(['status'])
@if ($status === 'terverifikasi')
    <x-ui.badge warna="hijau">Terverifikasi</x-ui.badge>
@else
    <x-ui.badge warna="kuning">Perlu verifikasi</x-ui.badge>
@endif
