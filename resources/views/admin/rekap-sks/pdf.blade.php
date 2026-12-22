@use('App\Support\TataRekapSks')
@php
    $berlabel = TataRekapSks::berlabel($dosen);
    $kelompokSaatIni = false;
    $no = 0;
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap SKS Dosen</title>
    <style>
        @page { margin: 24px 28px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 7px; color: #000; }
        .kepala { text-align: center; margin-bottom: 6px; line-height: 1.5; }
        .k1 { font-size: 11px; font-weight: bold; }
        .judul { text-align: center; font-weight: bold; font-size: 10px; margin: 4px 0 8px; line-height: 1.5; }
        table.rekap { width: 100%; border-collapse: collapse; }
        table.rekap th, table.rekap td { border: 1px solid #000; padding: 2px 3px; vertical-align: top; }
        table.rekap th { background: #e5e7eb; text-align: center; font-size: 6.5px; }
        table.rekap td.c { text-align: center; }
        table.rekap td.m { vertical-align: middle; }
        table.rekap tr.label td { background: #d9e2f3; font-weight: bold; text-align: left; vertical-align: middle; }
        table.rekap tr.total td { font-weight: bold; background: #f3f4f6; }
        thead { display: table-header-group; }
        tbody.blok, tr { page-break-inside: avoid; }
        table.ttd { width: 100%; margin-top: 14px; border-collapse: collapse; page-break-inside: avoid; font-size: 8.5px; }
        table.ttd td { padding: 1px 0; }
        table.ttd td.ruang { height: 44px; }
    </style>
</head>
<body>
    @include('admin.impor-ekspor.pdf-kepala')

    <div class="judul">{{ $judul }}<br>{{ $subjudul }}</div>

    @if (! empty($penanda))
        <div style="border: 1.5px solid #b45309; background: #fffbeb; color: #92400e; padding: 4px 6px; margin-bottom: 8px; font-weight: bold; text-align: center; font-size: 8px;">{{ $penanda }}</div>
    @endif

    @if (empty($dosen))
        <p>Tidak ada data dosen pada periode ini.</p>
    @else
        <table class="rekap">
            <thead>
                <tr>@foreach (TataRekapSks::KOLOM as $k)<th>{{ $k }}</th>@endforeach</tr>
            </thead>
            @foreach ($dosen as $d)
                @if ($berlabel && TataRekapSks::kelompokDari($d['kategori'] ?? null) !== $kelompokSaatIni)
                    @php $kelompokSaatIni = TataRekapSks::kelompokDari($d['kategori'] ?? null); $no = 0; @endphp
                    <tbody><tr class="label"><td colspan="14">{{ TataRekapSks::labelKelompok($kelompokSaatIni) }}</td></tr></tbody>
                @endif
                @php $no++; $baris = $d['baris'] ?: [null]; $rs = count($baris) + 1; @endphp
                <tbody class="blok">
                    @foreach ($baris as $i => $b)
                        <tr>
                            @if ($i === 0)
                                <td class="c m" rowspan="{{ $rs }}">{{ $no }}</td>
                                <td class="m" rowspan="{{ $rs }}">{{ $d['nama'] }}</td>
                                <td class="c m" rowspan="{{ $rs }}">{{ $d['kualifikasi'] }}</td>
                                <td class="c m" rowspan="{{ $rs }}">{{ $d['status'] }}</td>
                                <td class="c m" rowspan="{{ $rs }}">{{ $d['fungsional'] }}</td>
                                <td class="c m" rowspan="{{ $rs }}">{{ $d['struktural'] }}</td>
                                <td class="c m" rowspan="{{ $rs }}">{{ $d['wajib'] }}</td>
                            @endif
                            <td>{{ $b['mk'] ?? '' }}</td>
                            <td class="c">{{ $b['kelas'] ?? '' }}</td>
                            <td class="c">{{ $b['peserta'] ?? '' }}</td>
                            <td class="c">{{ $b['sks'] ?? '' }}</td>
                            <td class="c">{{ $b['prodi'] ?? '' }}</td>
                            @if ($i === 0)
                                <td class="c m" rowspan="{{ $rs }}">{{ $d['total'] }}</td>
                                <td class="c m" rowspan="{{ $rs }}">{{ $d['beban'] }}</td>
                            @endif
                        </tr>
                    @endforeach
                    <tr class="total"><td colspan="3" class="c">TOTAL</td><td class="c">{{ $d['total'] }}</td><td></td></tr>
                </tbody>
            @endforeach
        </table>

        <p style="margin-top:6px; font-size:7.5px;">{{ $ringkasan['dosen'] }} dosen &middot; {{ $ringkasan['sks'] }} SKS &middot; beban lebih: {{ $ringkasan['lebih'] }} dosen &middot; beban kurang: {{ $ringkasan['kurang'] }} dosen</p>
    @endif

    @include('admin.impor-ekspor.pdf-ttd')
</body>
</html>
