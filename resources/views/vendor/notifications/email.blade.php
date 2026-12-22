<x-mail::message>
{{-- Salam --}}
@if (! empty($greeting))
# {{ $greeting }}
@else
# Halo!
@endif

{{-- Isi awal --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Tombol --}}
@isset($actionText)
<?php
    $color = match ($level) {
        'success', 'error' => $level,
        default => 'primary',
    };
?>
<x-mail::button :url="$actionUrl" :color="$color">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Isi akhir --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Penutup --}}
@if (! empty($salutation))
{{ $salutation }}
@else
Hormat kami,<br>
{{ \App\Services\PengaturanService::nilai('nama_aplikasi') }}
@endif

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
Jika tombol "{{ $actionText }}" tidak dapat diklik, salin dan tempel alamat berikut ke browser Anda:
<span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>
