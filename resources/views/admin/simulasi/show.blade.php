<x-app-layout>
    <x-slot name="title">{{ $simulasi->nama }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $simulasi->nama }}</h1>
            <a href="{{ route('admin.simulasi.index') }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">&larr; Semua simulasi</a>
        </div>
    </x-slot>

    @php
        $m = $simulasi->metrik ?? [];
        $k = $validasi['kualitas'];
        $draft = $simulasi->status === 'draft';
        $warna = match ($simulasi->status) { 'dipilih' => 'hijau', 'diarsipkan' => 'abu', default => 'biru' };
    @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2 text-sm text-slate-600">
        <x-ui.badge :warna="$warna">{{ ucfirst($simulasi->status) }}</x-ui.badge>
        <span>Cakupan: {{ $simulasi->cakupan }}</span>
        <span>&middot; Dibuat {{ $simulasi->created_at?->format('d/m/Y H:i') }}</span>
        @if ($simulasi->pembuat)<span>&middot; oleh {{ $simulasi->pembuat->name }}</span>@endif
    </div>

    @if (! $draft)
        <div class="mb-4 rounded-lg border border-slate-300 bg-slate-50 p-3 text-sm text-slate-700">
            Simulasi ini berstatus <b>{{ $simulasi->status }}</b> sehingga tidak dapat dioptimalkan atau diterapkan lagi.
            @if (! empty($m['diterapkan']))
                Diterapkan: {{ $m['diterapkan']['jumlah'] }} jadwal
                @if (count($m['diterapkan']['ditolak']))dan {{ count($m['diterapkan']['ditolak']) }} ditolak @endif
            @endif
        </div>
    @endif

    {{-- Validasi --}}
    <div class="mb-6 rounded-xl border {{ $validasi['valid'] ? 'border-green-300 bg-green-50' : 'border-red-300 bg-red-50' }} p-4 text-sm">
        <p class="font-semibold {{ $validasi['valid'] ? 'text-green-800' : 'text-red-800' }}">
            {{ $validasi['valid'] ? 'Valid: tidak ada bentrok pada isi simulasi maupun terhadap jadwal resmi.' : count($validasi['bentrok']) . ' bentrok ditemukan.' }}
        </p>
        @if (! $validasi['valid'])
            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-red-900">
                @foreach (array_slice($validasi['bentrok'], 0, 20) as $b)<li>{{ $b['pesan'] }}</li>@endforeach
            </ul>
            <p class="mt-2 text-xs text-red-800">Penyebab umum: jadwal resmi diubah setelah simulasi dibuat. Buat simulasi baru atau hapus jadwal yang bentrok.</p>
        @endif
    </div>

    {{-- Kualitas --}}
    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Terjadwal</p><p class="text-2xl font-bold text-[color:var(--tema-utama)]">{{ $validasi['jumlah'] }}</p><p class="text-xs text-slate-500">dari {{ $m['total'] ?? 0 }} penugasan</p></div>
        <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Belum terjadwal</p><p class="text-2xl font-bold {{ count($validasi['belum']) ? 'text-red-700' : 'text-[color:var(--tema-utama)]' }}">{{ count($validasi['belum']) }}</p></div>
        <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Skor penalti</p><p class="text-2xl font-bold text-[color:var(--tema-utama)]">{{ $k['skor'] }}</p><p class="text-xs text-slate-500">makin kecil makin baik</p></div>
        <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Hari kuliah per kelas</p><p class="text-2xl font-bold text-[color:var(--tema-utama)]">{{ $k['hari_kuliah_kelas'] }}</p></div>
    </div>

    <div class="mb-6 overflow-x-auto rounded-xl bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-2">Ukuran</th><th class="px-4 py-2">Nilai</th><th class="px-4 py-2">Bobot penalti</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                <tr><td class="px-4 py-2">Sesi pada hari Sabtu</td><td class="px-4 py-2">{{ $k['sabtu'] }}</td><td class="px-4 py-2">{{ $bobot['sabtu'] }} per sesi</td></tr>
                <tr><td class="px-4 py-2">Sesi pada hari Jumat</td><td class="px-4 py-2">{{ $k['per_hari'][5] ?? 0 }}</td><td class="px-4 py-2">{{ $bobot['jumat'] }} per sesi</td></tr>
                <tr><td class="px-4 py-2">Kelas-hari dengan lebih dari {{ \App\Services\ScheduleOptimizationService::BATAS_SESI_PER_HARI }} sesi</td><td class="px-4 py-2">{{ $k['kelas_hari_padat'] }}</td><td class="px-4 py-2">{{ $bobot['kelas_padat'] }} per kelas-hari</td></tr>
                <tr><td class="px-4 py-2">Jam kosong di antara sesi satu kelas</td><td class="px-4 py-2">{{ round($k['jam_kosong_menit'] / 60, 1) }} jam</td><td class="px-4 py-2">{{ $bobot['jam_kosong_30m'] }} per 30 menit</td></tr>
                <tr><td class="px-4 py-2">Sesi dimulai pukul 15.30 atau lebih</td><td class="px-4 py-2">{{ $k['sesi_sore'] }}</td><td class="px-4 py-2">{{ $bobot['sesi_sore'] }} per sesi</td></tr>
                <tr><td class="px-4 py-2">Jenis ruangan tidak sesuai</td><td class="px-4 py-2">{{ $k['jenis_ruangan_salah'] }}</td><td class="px-4 py-2">{{ $bobot['jenis_ruangan'] }} per sesi</td></tr>
                <tr><td class="px-4 py-2">Melebihi kapasitas ruangan</td><td class="px-4 py-2">{{ $k['kapasitas_lebih'] }}</td><td class="px-4 py-2">{{ $bobot['kapasitas'] }} per sesi</td></tr>
                <tr><td class="px-4 py-2">Hari mengajar per dosen (rata-rata)</td><td class="px-4 py-2">{{ $k['hari_mengajar_dosen'] }}</td><td class="px-4 py-2 text-slate-400">informasi</td></tr>
            </tbody>
        </table>
    </div>

    @if (! empty($m['optimasi']))
        <div class="mb-6 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
            Optimasi terakhir: skor penalti <b>{{ $m['optimasi']['skor_sebelum'] }}</b> menjadi <b>{{ $m['optimasi']['skor_sesudah'] }}</b>,
            {{ $m['optimasi']['pindah'] }} sesi dipindah dalam {{ $m['optimasi']['putaran'] }} putaran ({{ $m['optimasi']['detik'] }} detik).
            @if (! empty($m['optimasi']['dibatalkan']))Tidak ada perbaikan yang menurunkan skor, jadi jadwal dibiarkan apa adanya.@endif
        </div>
    @endif

    @if (count($validasi['belum']))
        <div class="mb-6 overflow-x-auto rounded-xl bg-white shadow-sm">
            <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-red-700">Belum terjadwal ({{ count($validasi['belum']) }})</h2>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <tbody class="divide-y divide-slate-100">
                    @foreach ($validasi['belum'] as $b)
                        <tr><td class="px-4 py-2 font-medium">{{ $b['label'] }}</td><td class="px-4 py-2 text-slate-600">{{ $b['alasan'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if (count($validasi['peringatan']) || ! empty($m['peringatan']))
        <details class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <summary class="cursor-pointer font-medium">Catatan untuk diperiksa</summary>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs">
                @foreach ($validasi['peringatan'] as $w)<li>{{ $w }}</li>@endforeach
                @foreach ($m['peringatan'] ?? [] as $w)<li>{{ $w }}</li>@endforeach
            </ul>
        </details>
    @endif

    {{-- Aksi --}}
    @if ($draft)
        <div class="mb-6 flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.simulasi.optimalkan', $simulasi) }}">
                @csrf
                <x-ui.tombol type="submit" varian="garis">Optimalkan</x-ui.tombol>
            </form>
            <form method="POST" action="{{ route('admin.simulasi.terapkan', $simulasi) }}"
                  data-konfirmasi="Terapkan {{ $validasi['jumlah'] }} jadwal ke jadwal resmi sebagai Draft?">
                @csrf
                @if ($validasi['valid'] && $validasi['jumlah'] > 0)
                    <x-ui.tombol type="submit" varian="emas">Terapkan ke Jadwal Resmi</x-ui.tombol>
                @else
                    <x-ui.tombol type="button" varian="garis" disabled class="cursor-not-allowed opacity-50">Terapkan ke Jadwal Resmi</x-ui.tombol>
                @endif
            </form>
            <form method="POST" action="{{ route('admin.simulasi.arsip', $simulasi) }}">
                @csrf @method('PATCH')
                <x-ui.tombol type="submit" varian="garis">Arsipkan</x-ui.tombol>
            </form>
        </div>
    @endif
    <form method="POST" action="{{ route('admin.simulasi.destroy', $simulasi) }}" class="mb-6" data-konfirmasi="Hapus simulasi ini beserta isinya? Jadwal resmi tidak terpengaruh.">
        @csrf @method('DELETE')
        <button class="text-sm font-medium text-red-600 hover:underline">Hapus simulasi</button>
    </form>

    {{-- Isi --}}
    <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
        <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-[color:var(--tema-utama)]">Isi simulasi ({{ $isi->count() }})</h2>
        @if ($isi->isEmpty())
            <x-ui.kosong pesan="Simulasi ini tidak memuat jadwal." />
        @else
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-2">Hari</th><th class="px-4 py-2">Jam</th><th class="px-4 py-2">Mata Kuliah</th><th class="px-4 py-2">Dosen</th><th class="px-4 py-2">Kelas</th><th class="px-4 py-2">Ruang</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($isi as $j)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2">{{ $j->nama_hari }}</td>
                            <td class="whitespace-nowrap px-4 py-2">{{ substr($j->jam_mulai, 0, 5) }}-{{ substr($j->jam_selesai, 0, 5) }}</td>
                            <td class="px-4 py-2 font-medium">{{ $j->mataKuliah->nama }}</td>
                            <td class="px-4 py-2">{{ $j->dosen?->nama_lengkap ?? '-' }}</td>
                            <td class="px-4 py-2">{{ $j->kelas->sortBy('kode')->pluck('kode')->implode(', ') }}</td>
                            <td class="px-4 py-2">{{ $j->ruangan?->kode ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</x-app-layout>
