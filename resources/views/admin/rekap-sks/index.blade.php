<x-app-layout>
    <x-slot name="title">Rekap SKS Dosen</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Rekap SKS Dosen</h1>
            @if ($ta && $rekap && $rekap['dosen'])
                <div class="flex flex-wrap gap-2">
                    <x-ui.tombol :href="route($awalan . '.rekap-sks.pdf', $kueri)" varian="garis">Unduh PDF</x-ui.tombol>
                    <x-ui.tombol :href="route($awalan . '.rekap-sks.ekspor', $kueri)" varian="emas">Unduh Excel</x-ui.tombol>
                </div>
            @endif
        </div>
    </x-slot>

    @if ($belumResmi)
        <x-ui.banner-belum-resmi />
    @endif

    <p class="mb-4 max-w-3xl text-sm text-slate-500">
        Diambil dari jadwal resmi (bukan simulasi) dan beban tambahan dosen. SKS wajib mengikuti Pengaturan &gt; SKS Wajib Dosen.
        Beban lebih = total SKS dikurangi SKS wajib (negatif berarti kurang dari kewajiban).
    </p>

    <form method="GET" class="mb-4 flex flex-wrap items-center gap-2">
        <x-ui.filter-select name="tahun_akademik_id" :options="$opsiTa" placeholder="Pilih tahun akademik" :selected="$ta?->id" />
        @if ($opsiTampil)
            <x-ui.pilih-tampilan :tampil="$tampil" />
        @else
            <x-ui.filter-select name="status" :options="$status" placeholder="Semua status (kecuali versi lama)" />
        @endif
        <label class="inline-flex items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="semua_dosen" value="1" @checked($f['semua_dosen']) class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
            Sertakan dosen tanpa beban mengajar
        </label>
        <x-ui.tombol type="submit" varian="garis">Tampilkan</x-ui.tombol>
    </form>

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik." />
    @else
        @foreach ($rekap['peringatan'] as $pesan)
            <div class="mb-3 rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ $pesan }}</div>
        @endforeach

        <div class="mb-4 grid gap-3 sm:grid-cols-4">
            @foreach ([['Dosen', $rekap['ringkasan']['dosen']], ['Total SKS', $rekap['ringkasan']['sks']], ['Beban lebih', $rekap['ringkasan']['lebih']], ['Kurang dari wajib', $rekap['ringkasan']['kurang']]] as [$label, $angka])
                <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</p><p class="mt-1 text-2xl font-semibold text-[color:var(--tema-utama)]">{{ $angka }}</p></div>
            @endforeach
        </div>

        @if (empty($rekap['dosen']))
            <x-ui.kosong pesan="Belum ada jadwal resmi atau beban tambahan pada {{ $ta->nama_lengkap }}." />
        @else
            <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                        <tr><th class="px-4 py-3">No</th><th class="px-4 py-3">Nama dosen</th><th class="px-4 py-3">Jabatan struktural</th><th class="px-4 py-3 text-right">SKS wajib</th><th class="px-4 py-3 text-right">Mata kuliah (baris)</th><th class="px-4 py-3 text-right">Total SKS</th><th class="px-4 py-3 text-right">Beban lebih</th></tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @php($berlabel = \App\Support\TataRekapSks::berlabel($rekap['dosen']))
                        @php($kelompok = false)
                        @php($no = 0)
                        @foreach ($rekap['dosen'] as $d)
                            @if ($berlabel && $d['kategori'] !== $kelompok)
                                @php($kelompok = $d['kategori'])
                                @php($no = 0)
                                <tr class="bg-slate-100">
                                    <th colspan="7" scope="colgroup" class="px-4 py-2 text-left text-xs font-semibold uppercase tracking-wide text-[color:var(--tema-utama)]">{{ \App\Support\TataRekapSks::labelKelompok($kelompok) }}</th>
                                </tr>
                            @endif
                            @php($no++)
                            <tr class="hover:bg-slate-50">
                                <td class="px-4 py-3">{{ $no }}</td>
                                <td class="px-4 py-3 font-medium"><a href="{{ $awalan === 'admin' ? route('admin.dosen.show', $d['id']) : route('pimpinan.jadwal-dosen.index', ['dosen_id' => $d['id'], 'tahun_akademik_id' => $ta->id]) }}" class="hover:underline">{{ $d['nama'] }}</a></td>
                                <td class="px-4 py-3">{{ $d['struktural'] }}</td>
                                <td class="px-4 py-3 text-right">{{ $d['wajib'] }}</td>
                                <td class="px-4 py-3 text-right">{{ count($d['baris']) }}</td>
                                <td class="px-4 py-3 text-right">{{ $d['total'] }}</td>
                                <td class="px-4 py-3 text-right font-semibold {{ $d['beban'] > 0 ? 'text-amber-700' : ($d['beban'] < 0 ? 'text-slate-500' : 'text-green-700') }}">{{ $d['beban'] > 0 ? '+' : '' }}{{ $d['beban'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</x-app-layout>
