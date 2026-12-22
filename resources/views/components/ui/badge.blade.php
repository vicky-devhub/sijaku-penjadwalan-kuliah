@props(['warna' => 'abu'])
@php
    $kelas = match ($warna) {
        'hijau'  => 'bg-green-100 text-green-800',
        'kuning' => 'bg-amber-100 text-amber-800',
        'merah'  => 'bg-red-100 text-red-700',
        'biru'   => 'bg-blue-100 text-blue-800',
        default  => 'bg-slate-100 text-slate-600',
    };
@endphp
<span {{ $attributes->merge(['class' => "inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium $kelas"]) }}>{{ $slot }}</span>
