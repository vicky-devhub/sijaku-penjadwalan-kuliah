<x-app-layout>
    <x-slot name="title">Kalender Jadwal</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Kalender Jadwal Mingguan</h1>
            @if ($bisaUbah)<x-ui.tombol :href="route('admin.jadwal.index')" varian="garis">Daftar Jadwal</x-ui.tombol>@endif
        </div>
    </x-slot>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        @if (! $bisaUbah)<x-ui.pilih-tampilan :tampil="$tampil" />@endif
        <x-ui.filter-select name="kelas_id" :options="$opsiKelas" placeholder="Pilih kelas" />
        <x-ui.filter-select name="dosen_id" :options="$opsiDosen" placeholder="Pilih dosen" class="max-w-[16rem]" />
        <x-ui.filter-select name="ruangan_id" :options="$opsiRuangan" placeholder="Pilih ruangan" />
        <x-ui.tombol type="submit">Tampilkan</x-ui.tombol>
        <x-ui.tombol :href="route($awalan . '.kalender.index')" varian="garis">Reset</x-ui.tombol>
    </form>

    @if ($belumResmi)<x-ui.banner-belum-resmi />@endif

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik aktif." />
    @elseif (! $adaFilter)
        <x-ui.kosong pesan="Pilih kelas, dosen, atau ruangan untuk melihat jadwal mingguannya." />
    @else
        <p class="mb-2 text-xs text-slate-500">Periode {{ $ta->nama_lengkap }}. @if ($bisaUbah)Blok bergaris merah berarti jadwal itu bentrok dengan jadwal lain.@else {{ $belumResmi ? 'Blok kuning putus-putus: jadwal yang belum dipublikasikan.' : 'Hanya jadwal yang sudah dipublikasikan.' }}@endif</p>
        @php $tinggi = ($akhir - $awal) * $px; @endphp

        <div class="overflow-x-auto rounded-xl bg-white p-4 shadow-sm">
            <div class="flex min-w-[56rem]">
                {{-- Sumbu jam --}}
                <div class="relative w-12 shrink-0" style="height: {{ $tinggi + 28 }}px">
                    @for ($m = $awal; $m <= $akhir; $m += 60)
                        <span class="absolute right-2 -translate-y-1/2 text-[11px] text-slate-400" style="top: {{ 28 + ($m - $awal) * $px }}px">{{ sprintf('%02d.00', intdiv($m, 60)) }}</span>
                    @endfor
                </div>

                @foreach (\App\Models\Jadwal::HARI as $h => $namaHari)
                    <div class="min-w-0 flex-1 border-l border-slate-200">
                        <div class="h-7 text-center text-xs font-semibold uppercase tracking-wide text-[color:var(--tema-utama)]">{{ $namaHari }}</div>
                        <div class="relative" style="height: {{ $tinggi }}px">
                            @for ($m = $awal; $m <= $akhir; $m += 60)
                                <div class="absolute inset-x-0 border-t border-slate-100" style="top: {{ ($m - $awal) * $px }}px"></div>
                            @endfor

                            @foreach ($kolom[$h]['blok'] as $b)
                                @php
                                    $j = $b['jadwal'];
                                    $lebar = 100 / $kolom[$h]['jumlah'];
                                    $bentrok = in_array($j->id, $idBentrok, true);
                                @endphp
                                <{{ $bisaUbah ? 'a' : 'div' }} @if ($bisaUbah) href="{{ route('admin.jadwal.edit', $j) }}" @endif
                                   class="absolute overflow-hidden rounded border-l-4 px-1.5 py-1 text-[11px] leading-tight shadow-sm hover:z-10 hover:shadow-md
                                          {{ $bentrok ? 'border-red-600 bg-red-50 text-red-900 ring-1 ring-red-400' : 'border-[color:var(--tema-aksen)] bg-[color:color-mix(in_srgb,var(--tema-utama)_5%,transparent)] text-slate-800' }}"
                                   style="top: {{ ($b['mulai'] - $awal) * $px }}px; height: {{ ($b['selesai'] - $b['mulai']) * $px - 2 }}px; left: {{ $b['lajur'] * $lebar }}%; width: calc({{ $lebar }}% - 2px){{ (! $bisaUbah && $j->status !== 'published') ? '; border-left-style: dashed; border-left-color: #f59e0b; background: #fffbeb' : '' }}"
                                   title="{{ $j->mataKuliah->nama }} | {{ $j->dosen?->nama_lengkap }} | {{ $j->ruangan?->kode }}">
                                    <span class="block font-semibold">{{ $j->mataKuliah->nama }}</span>
                                    <span class="block text-slate-500">{{ substr($j->jam_mulai, 0, 5) }}-{{ substr($j->jam_selesai, 0, 5) }} &middot; {{ $j->ruangan?->kode ?? '-' }}</span>
                                    <span class="block text-slate-500">{{ $j->kelas->sortBy('kode')->pluck('kode')->implode(', ') }}</span>
                                    @if (! $bisaUbah && $j->status !== 'published')<span class="block font-medium text-amber-700">{{ $j->label_status }}</span>@endif
                                </{{ $bisaUbah ? 'a' : 'div' }}>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</x-app-layout>
