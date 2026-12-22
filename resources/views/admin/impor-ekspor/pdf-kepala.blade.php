@php
    $logo = \App\Services\LogoService::dataUri();
    $alamat = \App\Services\PengaturanService::nilai('alamat_institusi');
    $kontak = \App\Services\PengaturanService::nilai('kontak_institusi');
@endphp
<div class="kepala">
    @if ($logo)
        <table style="width:100%; border-collapse:collapse;">
            <tr>
                <td style="width:70px; vertical-align:middle;"><img src="{{ $logo }}" alt="" style="height:60px; width:60px;"></td>
                <td style="vertical-align:middle;">
    @endif
    <div class="k1">{{ mb_strtoupper(\App\Services\PengaturanService::institusi('universitas')) }}</div>
    <div class="k1">{{ mb_strtoupper(\App\Services\PengaturanService::institusi('fakultas')) }}</div>
    @if ($alamat)<div style="font-size:9px; text-align:center;">{{ $alamat }}</div>@endif
    @if ($kontak)<div style="font-size:9px; text-align:center;">{{ $kontak }}</div>@endif
    <div class="k2">JADWAL PERKULIAHAN SEMESTER {{ strtoupper($ta->periode) }}</div>
    <div class="k2">TAHUN AKADEMIK {{ strtoupper($ta->periode) }} {{ $ta->kode }}</div>
    <div class="k2">PROGRAM STUDI : {{ mb_strtoupper(\App\Services\PengaturanService::institusi('prodi')) }}</div>
    @if ($logo)
                </td>
                <td style="width:70px;"></td>
            </tr>
        </table>
    @endif
</div>
