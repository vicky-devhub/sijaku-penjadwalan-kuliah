<table class="ttd">
    <tr>
        <td style="width:55%">Mengetahui,</td>
        <td>{{ \App\Services\PengaturanService::institusi('kota') }}, {{ $tanggal }}</td>
    </tr>
    <tr>
        <td>{{ \App\Services\PengaturanService::institusi('jabatan_dekan') }},</td>
        <td>{{ \App\Services\PengaturanService::institusi('jabatan_kaprodi') }},</td>
    </tr>
    <tr><td class="ruang">&nbsp;</td><td class="ruang">&nbsp;</td></tr>
    <tr>
        <td><strong>{{ $pejabat['dekan_nama'] ?: '..............................' }}</strong></td>
        <td><strong>{{ $pejabat['kaprodi_nama'] ?: '..............................' }}</strong></td>
    </tr>
    <tr>
        <td>NIDN. {{ $pejabat['dekan_nidn'] ?: '..................' }}</td>
        <td>NIDN. {{ $pejabat['kaprodi_nidn'] ?: '..................' }}</td>
    </tr>
</table>
