<x-app-layout>
    <x-slot name="title">Laporan Monitoring</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Laporan Monitoring</h1>
            @if ($ta)
                <div class="flex flex-wrap gap-2">
                    <x-ui.tombol :href="route('pimpinan.laporan.pdf', $kueri)" varian="garis">Unduh PDF</x-ui.tombol>
                    <x-ui.tombol :href="route('pimpinan.laporan.ekspor', $kueri)" varian="emas">Unduh Excel</x-ui.tombol>
                </div>
            @endif
        </div>
    </x-slot>

    @if ($belumResmi)
        <x-ui.banner-belum-resmi />
    @endif

    <p class="mb-4 max-w-3xl text-sm text-slate-500">Ringkasan beban SKS dosen, pemakaian ruangan, kelas dan mata kuliah yang belum terjadwal, serta status pengajuan jadwal. Angka mengikuti pilihan jadwal yang ditampilkan.</p>

    <form method="GET" class="mb-5 flex flex-wrap items-center gap-2">
        <x-ui.filter-select name="tahun_akademik_id" :options="$opsiTa" placeholder="Pilih tahun akademik" :selected="$ta?->id" />
        <x-ui.pilih-tampilan :tampil="$tampil" />
        <x-ui.tombol type="submit" varian="garis">Tampilkan</x-ui.tombol>
    </form>

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik." />
    @else
        @php($b = $laporan['beban'])
        <div class="mb-6 grid grid-cols-2 gap-3 md:grid-cols-4">
            @foreach ([
                ['Jadwal dihitung', $laporan['jadwal']['total']],
                ['Dosen beban lebih', $b['lebih']],
                ['Dosen beban kurang', $b['kurang']],
                ['Belum terjadwal', count($laporan['belum']['penugasan'])],
            ] as [$label, $nilai])
                <div class="rounded-xl bg-white p-4 shadow-sm">
                    <p class="text-xs uppercase text-slate-500">{{ $label }}</p>
                    <p class="mt-1 text-2xl font-semibold text-[color:var(--tema-utama)]">{{ $nilai }}</p>
                </div>
            @endforeach
        </div>

        <section class="mb-8">
            <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Beban SKS dosen</h2>
            <p class="mb-2 text-xs text-slate-500">{{ $b['dosen'] }} dosen mengajar &middot; sesuai kewajiban: {{ $b['sesuai'] }}. Selisih = total SKS dikurangi SKS wajib.</p>
            @if (! $b['daftarLebih'] && ! $b['daftarKurang'])
                <x-ui.kosong pesan="Tidak ada dosen dengan beban lebih atau kurang." />
            @else
                <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b text-left text-xs uppercase text-slate-500"><th class="px-4 py-2">Dosen</th><th>Kelompok</th><th class="text-right">Wajib</th><th class="text-right">Total</th><th class="px-4 text-right">Selisih</th></tr></thead>
                        <tbody>
                            @foreach (array_merge($b['daftarLebih'], $b['daftarKurang']) as $d)
                                <tr class="border-b border-slate-100">
                                    <td class="px-4 py-2">{{ $d['nama'] }}</td><td class="text-slate-600">{{ $d['kelompok'] }}</td>
                                    <td class="text-right">{{ $d['wajib'] }}</td><td class="text-right">{{ $d['total'] }}</td>
                                    <td class="px-4 text-right font-medium {{ $d['beban'] > 0 ? 'text-red-700' : 'text-amber-700' }}">{{ $d['beban'] > 0 ? '+' : '' }}{{ $d['beban'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="mb-8">
            <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Pemakaian ruangan</h2>
            <p class="mb-2 text-xs text-slate-500">{{ $laporan['ruangan']['terpakai'] }} ruangan terpakai, {{ $laporan['ruangan']['kosong'] }} belum dipakai. Persentase terhadap Senin-Sabtu pukul 07.00-18.30.</p>
            @if (! $laporan['ruangan']['baris'])
                <x-ui.kosong pesan="Belum ada ruangan aktif." />
            @else
                <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b text-left text-xs uppercase text-slate-500"><th class="px-4 py-2">Ruangan</th><th>Jenis</th><th class="text-right">Kapasitas</th><th class="text-right">Sesi</th><th class="text-right">Jam</th><th class="px-4">Pemakaian</th></tr></thead>
                        <tbody>
                            @foreach ($laporan['ruangan']['baris'] as $r)
                                <tr class="border-b border-slate-100">
                                    <td class="px-4 py-2">{{ $r['kode'] }} <span class="text-xs text-slate-400">{{ $r['nama'] }}</span></td>
                                    <td class="text-slate-600">{{ $r['jenis'] }}</td>
                                    <td class="text-right">{{ $r['kapasitas'] ?? '-' }}</td>
                                    <td class="text-right">{{ $r['sesi'] }}</td><td class="text-right">{{ $r['jam'] }}</td>
                                    <td class="px-4">
                                        <div style="display:flex;align-items:center;gap:6px;">
                                            <div style="width:90px;height:8px;background:#e2e8f0;border-radius:4px;overflow:hidden;"><div style="width:{{ $r['persen'] }}%;height:8px;background:var(--tema-utama);"></div></div>
                                            <span class="text-xs">{{ $r['persen'] }}%</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="mb-8">
            <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Belum terjadwal</h2>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <p class="mb-1 text-xs text-slate-500">Mata kuliah ({{ count($laporan['belum']['penugasan']) }})</p>
                    @forelse ($laporan['belum']['penugasan'] as $p)
                        <div class="mb-2 rounded-xl bg-white p-3 text-sm shadow-sm"><strong>{{ $p['mk'] }}</strong> <span class="text-slate-500">{{ $p['sks'] }} SKS</span><br><span class="text-xs text-slate-500">Kelas {{ $p['kelas'] }} &middot; {{ $p['dosen'] }}</span></div>
                    @empty
                        <x-ui.kosong pesan="Semua mata kuliah sudah terjadwal." />
                    @endforelse
                </div>
                <div>
                    <p class="mb-1 text-xs text-slate-500">Kelas ({{ count($laporan['belum']['kelas']) }})</p>
                    @forelse ($laporan['belum']['kelas'] as $k)
                        <div class="mb-2 rounded-xl bg-white p-3 text-sm shadow-sm">{{ $k['kelas'] }} <span class="text-xs text-slate-500">semester {{ $k['semester'] ?? '-' }}</span></div>
                    @empty
                        <x-ui.kosong pesan="Semua kelas sudah terjadwal." />
                    @endforelse
                </div>
            </div>
        </section>

        <section class="mb-8">
            @php($pg = $laporan['pengajuan'])
            <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Status pengajuan jadwal</h2>
            <p class="mb-2 text-xs text-slate-500">Menunggu {{ $pg['menunggu'] }} &middot; disetujui {{ $pg['disetujui'] }} &middot; ditolak {{ $pg['ditolak'] }} &middot; dibatalkan {{ $pg['dibatalkan'] }}</p>
            @if (! $pg['daftar'])
                <x-ui.kosong pesan="Belum ada pengajuan pada periode ini." />
            @else
                <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
                    <table class="w-full text-sm">
                        <thead><tr class="border-b text-left text-xs uppercase text-slate-500"><th class="px-4 py-2">Semester</th><th>Status</th><th class="text-right">Jadwal</th><th>Diajukan</th><th>Diputuskan</th><th class="px-4">Catatan</th></tr></thead>
                        <tbody>
                            @foreach ($pg['daftar'] as $p)
                                <tr class="border-b border-slate-100"><td class="px-4 py-2">{{ $p['semester'] }}</td><td>{{ $p['status'] }}</td><td class="text-right">{{ $p['jadwal'] }}</td><td>{{ $p['diajukan'] }}</td><td>{{ $p['diputuskan'] }}</td><td class="px-4 text-slate-600">{{ $p['catatan'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif
</x-app-layout>
