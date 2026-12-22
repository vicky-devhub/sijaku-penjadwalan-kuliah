<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Monitoring</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #000; }
        .kepala { text-align: center; margin-bottom: 6px; line-height: 1.5; }
        .k1 { font-size: 12px; font-weight: bold; }
        .judul { text-align: center; font-weight: bold; font-size: 11px; margin: 4px 0 10px; line-height: 1.5; }
        h3 { font-size: 10px; margin: 12px 0 4px; }
        table.t { width: 100%; border-collapse: collapse; margin-bottom: 4px; }
        table.t th, table.t td { border: 1px solid #000; padding: 2px 4px; vertical-align: top; }
        table.t th { background: #e5e7eb; text-align: center; }
        .r { text-align: right; } .c { text-align: center; }
        thead { display: table-header-group; } tr { page-break-inside: avoid; }
        .ket { font-size: 8px; color: #333; margin-bottom: 3px; }
    </style>
</head>
<body>
    @include('admin.impor-ekspor.pdf-kepala')

    <div class="judul">LAPORAN MONITORING JADWAL KULIAH<br>SEMESTER {{ mb_strtoupper($ta->periode) }} TAHUN AKADEMIK {{ $ta->kode }}</div>

    @if (! empty($penanda))
        <div style="border: 1.5px solid #b45309; background: #fffbeb; color: #92400e; padding: 4px 6px; margin-bottom: 8px; font-weight: bold; text-align: center;">{{ $penanda }}</div>
    @endif

    @php($b = $laporan['beban'])
    <p class="ket">Jadwal dihitung: {{ $laporan['jadwal']['total'] }} &middot; dicetak {{ $tanggal }}</p>

    <h3>1. Beban SKS dosen</h3>
    <p class="ket">{{ $b['dosen'] }} dosen mengajar: beban lebih {{ $b['lebih'] }}, beban kurang {{ $b['kurang'] }}, sesuai {{ $b['sesuai'] }}.</p>
    @if ($b['daftarLebih'] || $b['daftarKurang'])
        <table class="t">
            <thead><tr><th>Dosen</th><th>Kelompok</th><th>SKS Wajib</th><th>Total SKS</th><th>Selisih</th></tr></thead>
            <tbody>
                @foreach (array_merge($b['daftarLebih'], $b['daftarKurang']) as $d)
                    <tr><td>{{ $d['nama'] }}</td><td>{{ $d['kelompok'] }}</td><td class="c">{{ $d['wajib'] }}</td><td class="c">{{ $d['total'] }}</td><td class="c">{{ $d['beban'] > 0 ? '+' : '' }}{{ $d['beban'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h3>2. Pemakaian ruangan</h3>
    <p class="ket">{{ $laporan['ruangan']['terpakai'] }} ruangan terpakai, {{ $laporan['ruangan']['kosong'] }} belum dipakai. Persentase terhadap Senin-Sabtu 07.00-18.30.</p>
    @if ($laporan['ruangan']['baris'])
        <table class="t">
            <thead><tr><th>Ruangan</th><th>Jenis</th><th>Kapasitas</th><th>Sesi</th><th>Jam</th><th>Pemakaian</th></tr></thead>
            <tbody>
                @foreach ($laporan['ruangan']['baris'] as $r)
                    <tr><td>{{ $r['kode'] }} {{ $r['nama'] }}</td><td>{{ $r['jenis'] }}</td><td class="c">{{ $r['kapasitas'] ?? '-' }}</td><td class="c">{{ $r['sesi'] }}</td><td class="c">{{ $r['jam'] }}</td><td class="c">{{ $r['persen'] }}%</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h3>3. Belum terjadwal</h3>
    <p class="ket">Mata kuliah: {{ count($laporan['belum']['penugasan']) }} &middot; kelas: {{ count($laporan['belum']['kelas']) }}</p>
    @if ($laporan['belum']['penugasan'])
        <table class="t">
            <thead><tr><th>Mata Kuliah</th><th>Kelas</th><th>SKS</th><th>Dosen</th></tr></thead>
            <tbody>
                @foreach ($laporan['belum']['penugasan'] as $p)
                    <tr><td>{{ $p['mk'] }}</td><td>{{ $p['kelas'] }}</td><td class="c">{{ $p['sks'] }}</td><td>{{ $p['dosen'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
    @if ($laporan['belum']['kelas'])
        <p class="ket">Kelas tanpa jadwal: {{ collect($laporan['belum']['kelas'])->map(fn ($k) => $k['kelas'])->implode(', ') }}</p>
    @endif

    @php($pg = $laporan['pengajuan'])
    <h3>4. Status pengajuan jadwal</h3>
    <p class="ket">Menunggu {{ $pg['menunggu'] }} &middot; disetujui {{ $pg['disetujui'] }} &middot; ditolak {{ $pg['ditolak'] }} &middot; dibatalkan {{ $pg['dibatalkan'] }}</p>
    @if ($pg['daftar'])
        <table class="t">
            <thead><tr><th>Semester</th><th>Status</th><th>Jadwal</th><th>Diajukan</th><th>Diputuskan</th><th>Catatan</th></tr></thead>
            <tbody>
                @foreach ($pg['daftar'] as $p)
                    <tr><td class="c">{{ $p['semester'] }}</td><td>{{ $p['status'] }}</td><td class="c">{{ $p['jadwal'] }}</td><td class="c">{{ $p['diajukan'] }}</td><td class="c">{{ $p['diputuskan'] }}</td><td>{{ $p['catatan'] }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif
</body>
</html>
