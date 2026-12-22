@props(['url'])
@php($logo = \App\Support\TataSurel::urlLogo())
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
@if ($logo)
<img src="{{ $logo }}" alt="Logo" style="height: 64px; width: 64px; object-fit: contain; display: block; margin: 0 auto 8px;">
@endif
{{ \App\Services\PengaturanService::nilai('nama_aplikasi') }}
</a>
</td>
</tr>
