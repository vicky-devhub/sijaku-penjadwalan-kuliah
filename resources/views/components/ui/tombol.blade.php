@props(['href' => null, 'varian' => 'utama', 'type' => 'button'])
@php
    $kelas = match ($varian) {
        'emas'  => 'bg-[color:var(--tema-aksen)] text-[color:var(--tema-utama)] hover:brightness-110',
        'garis' => 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50',
        'bahaya' => 'bg-red-600 text-white hover:bg-red-700',
        default => 'bg-[color:var(--tema-utama)] text-white hover:bg-[color:var(--tema-utama-hover)]',
    };
    $dasar = "inline-flex items-center justify-center rounded-lg px-4 py-2 text-sm font-medium transition $kelas";
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $dasar]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $dasar]) }}>{{ $slot }}</button>
@endif
