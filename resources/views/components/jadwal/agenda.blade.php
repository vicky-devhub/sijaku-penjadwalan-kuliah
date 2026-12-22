@props(['kelompok', 'kolom' => 'kelas', 'hariIni' => null, 'tampilStatus' => false])
@php $namaHari = \App\Models\Jadwal::HARI; @endphp

<div class="space-y-4">
    @foreach ($kelompok as $hari => $daftar)
        <section class="overflow-hidden rounded-xl bg-white shadow-sm {{ $hari === $hariIni ? 'ring-2 ring-[color:var(--tema-aksen)]' : '' }}">
            <h2 class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-4 py-2 text-sm font-semibold text-[color:var(--tema-utama)]">
                <span>{{ $namaHari[$hari] ?? 'Hari ' . $hari }}</span>
                @if ($hari === $hariIni)<span class="rounded-full bg-[color:var(--tema-aksen)] px-2 py-0.5 text-[11px] font-semibold text-[color:var(--tema-utama)]">Hari ini</span>@endif
            </h2>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] table-fixed divide-y divide-slate-100 text-sm">
                    <colgroup>
                        <col class="w-36">
                        <col>
                        <col class="w-56">
                        <col class="w-44">
                        @if ($tampilStatus)<col class="w-32">@endif
                    </colgroup>
                    <thead>
                        <tr class="text-left text-xs font-semibold uppercase tracking-wide text-slate-400">
                            <th scope="col" class="px-4 py-2">Jam</th>
                            <th scope="col" class="px-4 py-2">Mata Kuliah</th>
                            <th scope="col" class="px-4 py-2">{{ $kolom === 'dosen' ? 'Dosen' : 'Kelas' }}</th>
                            <th scope="col" class="px-4 py-2">Ruangan</th>
                            @if ($tampilStatus)<th scope="col" class="px-4 py-2">Status</th>@endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($daftar as $j)
                            <tr>
                                <td class="whitespace-nowrap px-4 py-3 align-top font-medium text-slate-700">{{ substr($j->jam_mulai, 0, 5) }}-{{ substr($j->jam_selesai, 0, 5) }}</td>
                                <td class="px-4 py-3 align-top">
                                    <p class="font-medium">{{ $j->mataKuliah?->nama }}</p>
                                    <p class="text-xs text-slate-500">{{ $j->penugasan?->sks_efektif ?? $j->mataKuliah?->sks }} SKS</p>
                                </td>
                                <td class="px-4 py-3 align-top text-slate-600">
                                    @if ($kolom === 'dosen')
                                        {{ $j->dosen?->nama_lengkap ?? '-' }}
                                    @else
                                        {{ $j->kelas->sortBy('kode')->pluck('kode')->implode(', ') }}
                                    @endif
                                </td>
                                <td class="px-4 py-3 align-top text-slate-600">{{ $j->ruangan?->nama ?? $j->ruangan?->kode ?? '-' }}</td>
                                @if ($tampilStatus)
                                    <td class="whitespace-nowrap px-4 py-3"><x-ui.badge :warna="$j->status === 'published' ? 'hijau' : ($j->status === 'approved' ? 'biru' : 'kuning')">{{ $j->label_status }}</x-ui.badge></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
</div>
