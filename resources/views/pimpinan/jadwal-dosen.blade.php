<x-app-layout>
    <x-slot name="title">Jadwal Dosen</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Jadwal Dosen</h1>
            @if ($ta && $jumlah > 0)
                <div class="flex gap-2">
                    <x-ui.tombol :href="route('pimpinan.jadwal-dosen.unduh', $kueri + ['format' => 'xlsx'])" varian="emas">Unduh Excel</x-ui.tombol>
                    <x-ui.tombol :href="route('pimpinan.jadwal-dosen.unduh', $kueri + ['format' => 'pdf'])" varian="garis">Unduh PDF</x-ui.tombol>
                </div>
            @endif
        </div>
    </x-slot>

    <p class="mb-4 max-w-3xl text-sm text-slate-500">
        Jadwal mengajar seluruh dosen. Bawaannya hanya jadwal yang sudah dipublikasikan; pilih "Dalam peninjauan" untuk ikut melihat jadwal yang sedang diajukan (draf tidak ditampilkan). Untuk total SKS dan beban lebih, lihat Rekap SKS Dosen.
    </p>

    <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
        <x-ui.filter-select name="tahun_akademik_id" :options="$opsiTa" placeholder="Pilih tahun akademik" :selected="$ta?->id" />
        <x-ui.pilih-tampilan :tampil="$tampil" />
        <x-ui.filter-select name="dosen_id" :options="$opsiDosen" placeholder="Semua dosen" />
        <x-ui.filter-select name="hari" :options="\App\Models\Jadwal::HARI" placeholder="Semua hari" />
        <x-ui.tombol type="submit" varian="garis">Tampilkan</x-ui.tombol>
        @if (request()->hasAny(['dosen_id', 'hari', 'tampil']))
            <x-ui.tombol :href="route('pimpinan.jadwal-dosen.index', ['tahun_akademik_id' => $ta?->id])" varian="garis">Reset</x-ui.tombol>
        @endif
    </form>

    @if ($belumResmi)<x-ui.banner-belum-resmi />@endif

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik." />
    @else
        <div class="mb-4 grid gap-3 sm:grid-cols-2">
            @foreach ([['Sesi mengajar', $jumlah], ['Dosen terjadwal', $jumlahDosen]] as [$label, $angka])
                <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</p><p class="mt-1 text-2xl font-semibold text-[color:var(--tema-utama)]">{{ $angka }}</p></div>
            @endforeach
        </div>

        @if ($jumlah === 0)
            <x-ui.kosong pesan="Belum ada jadwal {{ $belumResmi ? 'pada pilihan ini' : 'yang dipublikasikan' }} pada {{ $ta->nama_lengkap }} untuk pilihan ini." />
        @elseif ($dosenDipilih)
            <p class="mb-3 text-sm font-semibold text-[color:var(--tema-utama)]">{{ $dosenDipilih->nama_lengkap }}</p>
            <x-jadwal.agenda :kelompok="$kelompok" kolom="kelas" :tampil-status="$belumResmi" />
        @else
            {{-- Satu tabel berlebar kolom tetap agar semua dosen sejajar; tiap dosen satu <tbody> dengan baris judul --}}
            <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
                <table class="w-full text-sm" style="table-layout:fixed;min-width:820px">
                    <colgroup>
                        @if ($belumResmi)
                            <col style="width:8%"><col style="width:13%"><col style="width:24%"><col style="width:24%"><col style="width:9%"><col style="width:9%"><col style="width:13%">
                        @else
                            <col style="width:9%"><col style="width:14%"><col style="width:29%"><col style="width:28%"><col style="width:10%"><col style="width:10%">
                        @endif
                    </colgroup>
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-4 py-3">Hari</th><th class="px-4 py-3">Jam</th><th class="px-4 py-3">Mata kuliah</th><th class="px-4 py-3">Kelas</th><th class="px-4 py-3">Ruangan</th><th class="px-4 py-3 text-right">SKS</th>@if ($belumResmi)<th class="px-4 py-3">Status</th>@endif
                        </tr>
                    </thead>
                    @foreach ($perDosen as $nama => $baris)
                        <tbody class="border-t-2 border-slate-100">
                            <tr class="bg-slate-50">
                                <th colspan="5" scope="colgroup" class="px-4 py-2 text-left text-sm font-semibold text-[color:var(--tema-utama)]">{{ $nama }}</th>
                                <td class="px-4 py-2 text-right text-xs text-slate-500">{{ count($baris) }} sesi</td>@if ($belumResmi)<td></td>@endif
                            </tr>
                            @foreach ($baris as $b)
                                <tr class="border-t border-slate-100 align-top hover:bg-slate-50">
                                    <td class="px-4 py-2 font-medium text-slate-700">{{ $b['hari'] }}</td>
                                    <td class="whitespace-nowrap px-4 py-2">{{ $b['jam'] }}</td>
                                    <td class="px-4 py-2" style="overflow-wrap:anywhere">{{ $b['mk'] }}</td>
                                    <td class="px-4 py-2 text-slate-600" style="overflow-wrap:anywhere">{{ $b['kelas'] }}</td>
                                    <td class="px-4 py-2 text-slate-600">{{ $b['ruang'] ?: '-' }}</td>
                                    <td class="whitespace-nowrap px-4 py-2 text-right text-slate-600">{{ $b['sks'] }} SKS</td>
                                    @if ($belumResmi)<td class="px-4 py-2"><x-ui.badge :warna="$b['kunci_status'] === 'published' ? 'hijau' : ($b['kunci_status'] === 'approved' ? 'biru' : 'kuning')">{{ $b['status'] }}</x-ui.badge></td>@endif
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
    @endif
</x-app-layout>
