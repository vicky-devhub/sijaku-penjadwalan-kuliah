<x-app-layout>
    <x-slot name="title">Dashboard Admin</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Dashboard Administrator</h1>
            <p class="text-sm text-slate-500">Periode aktif:
                <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta?->nama_lengkap ?? 'belum diatur' }}</span>
            </p>
        </div>
    </x-slot>

    @unless ($ta)
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            Belum ada tahun akademik yang aktif. <a href="{{ route('admin.tahun-akademik.index') }}" class="font-semibold underline">Atur di sini</a>.
        </div>
    @endunless

    {{-- Kartu statistik --}}
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($statistik as $s)
            @php $tag = $s['rute'] ? 'a' : 'div'; @endphp
            <{{ $tag }} @if ($s['rute']) href="{{ route($s['rute']) }}" @endif
                class="block rounded-xl border-l-4 border-[color:var(--tema-utama)] bg-white p-5 shadow-sm {{ $s['rute'] ? 'transition hover:shadow-md' : '' }}">
                <p class="text-xs uppercase tracking-wide text-slate-500">{{ $s['label'] }}</p>
                <p class="mt-1 text-3xl font-bold text-[color:var(--tema-utama)]">{{ number_format($s['nilai'], 0, ',', '.') }}</p>
            </{{ $tag }}>
        @endforeach
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        {{-- Kelas per semester --}}
        <div class="rounded-xl bg-white p-6 shadow-sm lg:col-span-2">
            <h2 class="font-semibold text-[color:var(--tema-utama)]">Jumlah Kelas per Semester</h2>
            @php $maks = max(1, (int) $kelasPerSemester->max()); @endphp
            @if ($kelasPerSemester->isEmpty())
                <p class="mt-3 text-sm text-slate-500">Belum ada kelas pada periode aktif.</p>
            @else
                <div class="mt-4 space-y-2">
                    @foreach (range(1, 8) as $angka)
                        @php $jumlah = (int) ($kelasPerSemester[$angka] ?? 0); @endphp
                        <div class="flex items-center gap-3 text-sm">
                            <span class="w-20 shrink-0 text-slate-600">Semester {{ $angka }}</span>
                            <div class="h-5 flex-1 overflow-hidden rounded bg-slate-100">
                                <div class="h-full rounded bg-[color:var(--tema-utama)]" style="width: {{ round($jumlah / $maks * 100) }}%"></div>
                            </div>
                            <span class="w-8 text-right font-medium">{{ $jumlah }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Perlu perhatian --}}
        <div class="rounded-xl bg-white p-6 shadow-sm">
            <h2 class="font-semibold text-[color:var(--tema-utama)]">Perlu Perhatian</h2>
            <ul class="mt-3 space-y-2 text-sm">
                @foreach ($perluVerifikasi as $p)
                    <li class="flex items-center justify-between">
                        <a href="{{ route($p['rute'], ['status' => 'perlu_verifikasi']) }}" class="text-slate-700 hover:underline">{{ $p['label'] }} perlu verifikasi</a>
                        <x-ui.badge :warna="$p['jumlah'] > 0 ? 'kuning' : 'hijau'">{{ $p['jumlah'] }}</x-ui.badge>
                    </li>
                @endforeach
                <li class="flex items-center justify-between border-t border-slate-100 pt-2">
                    <a href="{{ route('admin.dosen.index', ['akun' => 'belum']) }}" class="text-slate-700 hover:underline">Dosen belum punya akun</a>
                    <x-ui.badge>{{ $peringatan['dosen_tanpa_akun'] }}</x-ui.badge>
                </li>
                <li class="flex items-center justify-between border-t border-slate-100 pt-2">
                    <a href="{{ route('admin.penugasan.index', ['jadwal' => 'belum']) }}" class="text-slate-700 hover:underline">Penugasan belum dijadwalkan</a>
                    <x-ui.badge :warna="$peringatan['penugasan_belum_dijadwalkan'] > 0 ? 'kuning' : 'hijau'">{{ $peringatan['penugasan_belum_dijadwalkan'] }}</x-ui.badge>
                </li>
                <li class="flex items-center justify-between">
                    <a href="{{ route('admin.bentrok.index') }}" class="text-slate-700 hover:underline">Bentrok jadwal</a>
                    <x-ui.badge :warna="$peringatan['jumlah_bentrok'] > 0 ? 'merah' : 'hijau'">{{ $peringatan['jumlah_bentrok'] }}</x-ui.badge>
                </li>
                <li class="flex items-center justify-between">
                    <a href="{{ route('admin.mahasiswa.index', ['kelas_id' => 0]) }}" class="text-slate-700 hover:underline">Mahasiswa belum punya kelas</a>
                    <x-ui.badge>{{ $peringatan['mahasiswa_tanpa_kelas'] }}</x-ui.badge>
                </li>
            </ul>
        </div>
    </div>

    {{-- Aktivitas terbaru --}}
    <div class="mt-6 rounded-xl bg-white p-6 shadow-sm">
        <h2 class="font-semibold text-[color:var(--tema-utama)]">Aktivitas Terbaru</h2>
        @forelse ($aktivitas as $a)
            <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-100 py-2 text-sm last:border-0">
                <p><span class="font-medium">{{ $a->user?->name ?? 'Sistem' }}</span> <span class="text-slate-600">{{ $a->deskripsi ?? $a->aksi }}</span></p>
                <p class="text-xs text-slate-400">{{ $a->created_at?->format('d/m/Y H:i') }}</p>
            </div>
        @empty
            <p class="mt-3 text-sm text-slate-500">Belum ada aktivitas tercatat.</p>
        @endforelse
    </div>

    <p class="mt-6 text-xs text-slate-400">Basis data: {{ $namaDatabase }}</p>
</x-app-layout>
