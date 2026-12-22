<x-app-layout>
    <x-slot name="title">Pratinjau Penjadwalan Otomatis</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Pratinjau Penjadwalan Otomatis</h1>
            <p class="text-sm text-slate-500">Periode: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta?->nama_lengkap }}</span></p>
        </div>
    </x-slot>

    @php $m = $hasil['metrik']; $o = $hasil['opsi']; @endphp

    <div class="mb-4 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900">
        Ini hanya pratinjau: belum ada jadwal yang disimpan. Periksa hasilnya, lalu tekan <b>Terapkan</b> di bagian bawah.
    </div>

    <div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Penugasan diproses</p><p class="text-2xl font-bold text-[color:var(--tema-utama)]">{{ $m['total'] }}</p></div>
        <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Berhasil dijadwalkan</p><p class="text-2xl font-bold text-green-700">{{ $m['berhasil'] }} <span class="text-sm font-medium">({{ $m['persen'] }}%)</span></p></div>
        <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Belum terjadwal</p><p class="text-2xl font-bold {{ $m['gagal'] ? 'text-red-700' : 'text-[color:var(--tema-utama)]' }}">{{ $m['gagal'] }}</p></div>
        <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Waktu hitung</p><p class="text-2xl font-bold text-[color:var(--tema-utama)]">{{ $m['detik'] }} dtk</p></div>
    </div>

    <div class="mb-4 flex flex-wrap items-center gap-2 text-xs text-slate-600">
        <span>Sebaran per hari:</span>
        @foreach (\App\Models\Jadwal::HARI as $no => $nama)
            <x-ui.badge>{{ $nama }}: {{ $m['per_hari'][$no] ?? 0 }}</x-ui.badge>
        @endforeach
        <span class="ml-2">Node: {{ $m['node'] }} · Mundur: {{ $m['mundur'] }}</span>
        @if ($m['serakah'])<x-ui.badge warna="kuning">Tidak ada susunan yang memuat semua penugasan</x-ui.badge>@endif
        @if ($m['waktu_habis'])<x-ui.badge warna="kuning">Batas waktu tercapai</x-ui.badge>@elseif ($m['menyerah'])<x-ui.badge warna="kuning">Anggaran mundur habis</x-ui.badge>@endif
    </div>

    @if ($hasil['dihapus'])
        <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">{{ $hasil['dihapus'] }} draft otomatis lama akan diganti bila Anda menerapkan hasil ini.</div>
    @endif

    @if ($m['total'] === 0)
        <x-ui.kosong pesan="Tidak ada penugasan yang perlu dijadwalkan pada cakupan ini." />
    @endif

    @if (count($hasil['gagal']))
        <div class="mb-6 overflow-x-auto rounded-xl bg-white shadow-sm">
            <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-red-700">Belum terjadwal ({{ count($hasil['gagal']) }})</h2>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-2">Penugasan</th><th class="px-4 py-2">Penyebab</th></tr></thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($hasil['gagal'] as $g)
                        <tr><td class="px-4 py-2 font-medium">{{ \App\Services\AutoSchedulingService::label($g['penugasan']) }}</td><td class="px-4 py-2 text-slate-600">{{ $g['alasan'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if (count($hasil['peringatan']))
        <details class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <summary class="cursor-pointer font-medium">{{ count(array_unique($hasil['peringatan'])) }} catatan untuk diperiksa</summary>
            <ul class="mt-2 list-disc space-y-1 pl-5 text-xs">
                @foreach (array_unique($hasil['peringatan']) as $w)<li>{{ $w }}</li>@endforeach
            </ul>
        </details>
    @endif

    @if (count($hasil['dijadwalkan']))
        <div class="mb-6 overflow-x-auto rounded-xl bg-white shadow-sm">
            <h2 class="border-b border-slate-100 px-4 py-3 text-sm font-semibold text-[color:var(--tema-utama)]">Susunan jadwal usulan ({{ count($hasil['dijadwalkan']) }})</h2>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-2">Hari</th><th class="px-4 py-2">Jam</th><th class="px-4 py-2">Mata Kuliah</th><th class="px-4 py-2">Dosen</th><th class="px-4 py-2">Kelas</th><th class="px-4 py-2">Ruang</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($hasil['dijadwalkan'] as $b)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2">{{ \App\Models\Jadwal::HARI[$b['hari']] }}</td>
                            <td class="whitespace-nowrap px-4 py-2">{{ substr($b['jam_mulai'], 0, 5) }}-{{ substr($b['jam_selesai'], 0, 5) }}</td>
                            <td class="px-4 py-2 font-medium">{{ $b['penugasan']->mataKuliah->nama }}</td>
                            <td class="px-4 py-2">{{ $b['penugasan']->dosen?->nama_lengkap ?? '-' }}</td>
                            <td class="px-4 py-2">{{ $b['penugasan']->kelas->sortBy('kode')->pluck('kode')->implode(', ') }}</td>
                            <td class="px-4 py-2">{{ $b['ruangan']->kode }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="flex flex-wrap gap-2">
        <x-ui.tombol :href="route('admin.otomatis.index')" varian="garis">Ubah Opsi</x-ui.tombol>

        @if (count($hasil['dijadwalkan']) || $hasil['dihapus'])
            <form method="POST" action="{{ route('admin.otomatis.terapkan') }}" data-konfirmasi="Simpan {{ count($hasil['dijadwalkan']) }} jadwal sebagai Draft?">
                @csrf
                @foreach ($o['semester'] as $s)<input type="hidden" name="semester[]" value="{{ $s }}">@endforeach
                @foreach ($o['hari'] as $h)<input type="hidden" name="hari[]" value="{{ $h }}">@endforeach
                <input type="hidden" name="hindari_sabtu" value="{{ $o['hindari_sabtu'] ? 1 : 0 }}">
                <input type="hidden" name="jadwal_ulang" value="{{ $o['jadwal_ulang'] ? 1 : 0 }}">
                <input type="hidden" name="hanya_terverifikasi" value="{{ $o['hanya_terverifikasi'] ? 1 : 0 }}">
                <input type="hidden" name="maks_detik" value="{{ $o['maks_detik'] }}">
                <input type="hidden" name="maks_mundur" value="{{ $o['maks_mundur'] }}">
                <input type="hidden" name="seed" value="{{ $o['seed'] }}">
                <x-ui.tombol type="submit" varian="emas">Terapkan sebagai Draft</x-ui.tombol>
            </form>
        @endif
    </div>
</x-app-layout>
