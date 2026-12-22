<x-app-layout>
    <x-slot name="title">Persetujuan Jadwal</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Persetujuan Jadwal</h1></x-slot>

    <p class="mb-4 max-w-3xl text-sm text-slate-500">Admin mengajukan jadwal satu semester untuk Anda setujui sebelum dipublikasikan. Tinjau pengajuan, lalu setujui atau tolak dengan alasan.</p>

    <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Menunggu keputusan ({{ $menunggu->count() }})</h2>
    @if ($menunggu->isEmpty())
        <x-ui.kosong pesan="Tidak ada pengajuan yang menunggu." />
    @else
        <div class="mb-8 space-y-3">
            @foreach ($menunggu as $p)
                <a href="{{ route('pimpinan.pengajuan.show', $p) }}" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border-l-4 border-[color:var(--tema-aksen)] bg-white p-4 shadow-sm hover:shadow-md">
                    <div>
                        <p class="font-semibold text-[color:var(--tema-utama)]">Semester {{ $p->semester }} &middot; {{ $p->jumlah_jadwal }} jadwal</p>
                        <p class="text-sm text-slate-500">{{ $p->tahunAkademik?->nama_lengkap }} &middot; diajukan {{ $p->nama_pengaju ?? 'admin' }}, {{ $p->created_at->format('d/m/Y H:i') }}</p>
                        @if ($p->catatan_pengaju)<p class="mt-1 text-sm text-slate-600">Catatan admin: {{ $p->catatan_pengaju }}</p>@endif
                    </div>
                    <span class="text-sm font-medium text-[color:var(--tema-utama)]">Tinjau &rarr;</span>
                </a>
            @endforeach
        </div>
    @endif

    <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Riwayat</h2>
    @if ($riwayat->isEmpty())
        <x-ui.kosong pesan="Belum ada riwayat pengajuan." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="w-full text-sm">
                <thead><tr class="border-b text-left text-xs uppercase text-slate-500"><th class="px-4 py-2">Semester</th><th>Jadwal</th><th>Status</th><th>Diputuskan</th><th>Catatan</th><th></th></tr></thead>
                <tbody>
                    @foreach ($riwayat as $p)
                        <tr class="border-b border-slate-100">
                            <td class="px-4 py-2">{{ $p->semester }} <span class="text-xs text-slate-400">{{ $p->tahunAkademik?->kode }}</span></td>
                            <td>{{ $p->jumlah_jadwal }}</td>
                            <td><x-ui.badge :warna="['disetujui' => 'hijau', 'ditolak' => 'merah'][$p->status] ?? 'abu'">{{ $p->label_status }}</x-ui.badge></td>
                            <td class="text-slate-600">{{ $p->diputuskan_pada?->format('d/m/Y H:i') ?? '-' }}@if ($p->nama_pemutus)<br><span class="text-xs text-slate-400">{{ $p->nama_pemutus }}</span>@endif</td>
                            <td class="max-w-xs text-slate-600">{{ $p->catatan_putusan ?: '-' }}</td>
                            <td class="px-4 text-right"><a href="{{ route('pimpinan.pengajuan.show', $p) }}" class="text-[color:var(--tema-utama)] underline">Lihat</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
