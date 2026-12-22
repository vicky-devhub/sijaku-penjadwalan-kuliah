<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Jadwal Dosen</title>
    <style>
        @page { margin: 26px 34px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #000; }
        .kepala { text-align: center; margin-bottom: 8px; line-height: 1.5; }
        .k1 { font-size: 12px; font-weight: bold; }
        .k2 { font-size: 10px; font-weight: bold; }
        table.jadwal { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        table.jadwal th, table.jadwal td { border: 1px solid #000; padding: 2px 4px; }
        table.jadwal th { background: #e5e7eb; text-align: center; }
        thead { display: table-header-group; }
        tr { page-break-inside: avoid; }
        table.ttd { width: 100%; margin-top: 14px; border-collapse: collapse; page-break-inside: avoid; }
        table.ttd td { padding: 1px 0; }
        table.ttd td.ruang { height: 44px; }
    </style>
</head>
<body>
    @include('admin.impor-ekspor.pdf-kepala')

    @if (! empty($penanda))
        <div style="border: 1.5px solid #b45309; background: #fffbeb; color: #92400e; padding: 4px 6px; margin-bottom: 8px; font-weight: bold; text-align: center;">{{ $penanda }}</div>
    @endif

    @if (empty($susun))
        <p>Tidak ada jadwal yang sesuai dengan filter.</p>
    @else
        <table class="jadwal">
            <thead>
                <tr>@foreach ($judul as $j)<th>{{ $j }}</th>@endforeach</tr>
            </thead>
            <tbody>
                @foreach ($susun as $baris)
                    <tr>
                        @foreach ($baris as $sel)<td>{{ $sel }}</td>@endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @include('admin.impor-ekspor.pdf-ttd')
</body>
</html>
