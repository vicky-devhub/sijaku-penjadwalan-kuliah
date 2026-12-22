<x-app-layout>
    <x-slot name="title">Bandingkan Simulasi</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Bandingkan Simulasi</h1>
            <a href="{{ route('admin.simulasi.index') }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">&larr; Semua simulasi</a>
        </div>
    </x-slot>

    <p class="mb-4 text-sm text-slate-600">Peringkat: lebih sedikit penugasan yang belum terjadwal, lalu lebih sedikit bentrok, lalu skor penalti terkecil.</p>

    @php
        $baris_ukuran = [
            ['Terjadwal', fn ($b) => $b['validasi']['jumlah']],
            ['Belum terjadwal', fn ($b) => count($b['validasi']['belum'])],
            ['Bentrok', fn ($b) => count($b['validasi']['bentrok'])],
            ['Skor penalti', fn ($b) => $b['validasi']['kualitas']['skor']],
            ['Sesi Sabtu', fn ($b) => $b['validasi']['kualitas']['sabtu']],
            ['Kelas-hari padat', fn ($b) => $b['validasi']['kualitas']['kelas_hari_padat']],
            ['Jam kosong (jam)', fn ($b) => round($b['validasi']['kualitas']['jam_kosong_menit'] / 60, 1)],
            ['Sesi sore', fn ($b) => $b['validasi']['kualitas']['sesi_sore']],
            ['Hari kuliah per kelas', fn ($b) => $b['validasi']['kualitas']['hari_kuliah_kelas']],
            ['Hari mengajar per dosen', fn ($b) => $b['validasi']['kualitas']['hari_mengajar_dosen']],
        ];
    @endphp

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Ukuran</th>
                    @foreach ($baris as $b)
                        <th class="px-4 py-3">
                            #{{ $b['peringkat'] }} {{ $b['simulasi']->nama }}
                            @if ($b['peringkat'] === 1)<x-ui.badge warna="hijau">Terbaik</x-ui.badge>@endif
                        </th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($baris_ukuran as [$label, $ambil])
                    <tr>
                        <td class="px-4 py-2 font-medium">{{ $label }}</td>
                        @foreach ($baris as $b)<td class="px-4 py-2">{{ $ambil($b) }}</td>@endforeach
                    </tr>
                @endforeach
                <tr>
                    <td class="px-4 py-2 font-medium">Status</td>
                    @foreach ($baris as $b)<td class="px-4 py-2">{{ ucfirst($b['simulasi']->status) }}</td>@endforeach
                </tr>
                <tr>
                    <td class="px-4 py-2"></td>
                    @foreach ($baris as $b)<td class="px-4 py-2"><a href="{{ route('admin.simulasi.show', $b['simulasi']) }}" class="font-medium text-[color:var(--tema-utama)] hover:underline">Buka</a></td>@endforeach
                </tr>
            </tbody>
        </table>
    </div>
</x-app-layout>
