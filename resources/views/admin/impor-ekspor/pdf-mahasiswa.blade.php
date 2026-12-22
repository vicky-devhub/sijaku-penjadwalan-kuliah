<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Jadwal Perkuliahan Mahasiswa</title>
    <style>
        @page { margin: 26px 34px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #000; }
        .kepala { text-align: center; margin-bottom: 8px; line-height: 1.5; }
        .k1 { font-size: 12px; font-weight: bold; }
        .k2 { font-size: 10px; font-weight: bold; }
        h3 { font-size: 10px; margin: 10px 0 4px; }
        table.jadwal { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.jadwal th, table.jadwal td { border: 1px solid #000; padding: 2px 4px; vertical-align: middle; }
        table.jadwal th { background: #e5e7eb; text-align: center; }
        td.c { text-align: center; }
        td.kelas { text-align: center; font-weight: bold; }
        tr.total td { font-weight: bold; }
        .blok { page-break-inside: avoid; }
        table.ttd { width: 100%; margin-top: 14px; border-collapse: collapse; page-break-inside: avoid; }
        table.ttd td { padding: 1px 0; }
        table.ttd td.ruang { height: 44px; }
    </style>
</head>
<body>
    @include('admin.impor-ekspor.pdf-kepala')

    @forelse ($susun['semester'] as $angka => $daftarKelas)
        <h3>SEMESTER {{ $angka }}</h3>
        @foreach ($daftarKelas as $blok)
            <div class="blok">
                <table class="jadwal">
                    <thead>
                        <tr>
                            <th style="width:9%">{{ $judul[0] }}</th><th>{{ $judul[1] }}</th><th style="width:4%">{{ $judul[2] }}</th><th style="width:13%">{{ $judul[3] }}</th>
                            <th style="width:7%">{{ $judul[4] }}</th><th style="width:8%">{{ $judul[5] }}</th><th style="width:27%">{{ $judul[6] }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($blok['baris'] as $i => $b)
                            <tr>
                                @if ($i === 0)<td class="kelas" rowspan="{{ count($blok['baris']) + 1 }}">{{ $blok['kelas'] }}</td>@endif
                                <td>{{ $b['mk'] }}</td>
                                <td class="c">{{ $b['sks'] }}</td>
                                <td class="c">{{ $b['jam'] }}</td>
                                <td class="c">{{ $b['hari'] }}</td>
                                <td class="c">{{ $b['ruang'] }}</td>
                                <td>{{ $b['dosen'] }}</td>
                            </tr>
                        @endforeach
                        <tr class="total"><td>Total SKS</td><td class="c">{{ $blok['total'] }}</td><td colspan="4"></td></tr>
                    </tbody>
                </table>
            </div>
        @endforeach
    @empty
        @if (empty($susun['agama']))<p>Tidak ada jadwal yang sesuai dengan filter.</p>@endif
    @endforelse

    @if (! empty($susun['agama']))
        <h3>MATA KULIAH PENDIDIKAN AGAMA</h3>
        <table class="jadwal">
            <thead>
                <tr>
                    <th style="width:14%">{{ $judul[0] }}</th><th>{{ $judul[1] }}</th><th style="width:4%">{{ $judul[2] }}</th><th style="width:13%">{{ $judul[3] }}</th>
                    <th style="width:7%">{{ $judul[4] }}</th><th style="width:8%">{{ $judul[5] }}</th><th style="width:25%">{{ $judul[6] }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($susun['agama'] as $b)
                    <tr>
                        <td>{{ $b['kelas'] }}</td><td>{{ $b['mk'] }}</td><td class="c">{{ $b['sks'] }}</td><td class="c">{{ $b['jam'] }}</td>
                        <td class="c">{{ $b['hari'] }}</td><td class="c">{{ $b['ruang'] }}</td><td>{{ $b['dosen'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @include('admin.impor-ekspor.pdf-ttd')
</body>
</html>
