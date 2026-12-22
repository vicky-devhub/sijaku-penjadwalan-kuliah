<x-app-layout>
    <x-slot name="title">Deteksi Bentrok</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Deteksi Bentrok</h1>
            <p class="text-sm text-slate-500">Periode: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta?->nama_lengkap ?? 'belum diatur' }}</span></p>
        </div>
    </x-slot>

    <p class="mb-4 text-sm text-slate-600">Halaman ini memindai seluruh jadwal resmi pada periode aktif dan mencari dosen, ruangan, atau kelas yang dipakai bersamaan.
        Dua mata kuliah Agama yang berbeda pada kelas yang sama tidak dihitung bentrok.</p>

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik aktif." />
    @elseif (count($daftar) === 0)
        <div class="rounded-xl border border-green-300 bg-green-50 p-6 text-sm text-green-800">Tidak ditemukan bentrok pada jadwal periode ini.</div>
    @else
        <div class="mb-4 flex flex-wrap gap-2 text-sm">
            @foreach (['dosen' => 'Dosen', 'ruangan' => 'Ruangan', 'kelas' => 'Kelas'] as $kunci => $label)
                <x-ui.badge warna="merah">{{ $label }}: {{ $ringkasan[$kunci] ?? 0 }}</x-ui.badge>
            @endforeach
        </div>

        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Jenis</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3 text-right">Perbaiki</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $b)
                        <tr>
                            <td class="px-4 py-3"><x-ui.badge warna="merah">{{ ucfirst($b['jenis']) }}</x-ui.badge></td>
                            <td class="px-4 py-3">{{ $b['pesan'] }}</td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                <a href="{{ route('admin.jadwal.edit', $b['a']) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah {{ $b['a']->mataKuliah?->nama }}</a>
                                <a href="{{ route('admin.jadwal.edit', $b['b']) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah {{ $b['b']->mataKuliah?->nama }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
