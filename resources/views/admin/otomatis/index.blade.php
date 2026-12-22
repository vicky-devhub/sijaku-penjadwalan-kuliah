<x-app-layout>
    <x-slot name="title">Penjadwalan Otomatis</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Penjadwalan Otomatis</h1>
            <p class="text-sm text-slate-500">Periode: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta?->nama_lengkap ?? 'belum diatur' }}</span></p>
        </div>
    </x-slot>

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik aktif. Aktifkan satu periode terlebih dahulu." />
    @else
        @if (session('ringkasan'))
            @php $r = session('ringkasan'); @endphp
            <div class="mb-6 rounded-xl border border-green-300 bg-green-50 p-4 text-sm text-green-900">
                <p class="font-semibold">Penjadwalan otomatis selesai dalam {{ $r['detik'] }} detik.</p>
                <p class="mt-1">{{ $r['tersimpan'] }} jadwal disimpan sebagai <b>Draft</b>@if ($r['dihapus']), {{ $r['dihapus'] }} draft otomatis lama diganti @endif.
                    {{ count($r['gagal']) }} penugasan belum terjadwal.
                    <a href="{{ route('admin.jadwal.index') }}" class="font-medium underline">Lihat daftar jadwal</a> atau
                    <a href="{{ route('admin.kalender.index') }}" class="font-medium underline">kalender</a>.</p>

                @if (count($r['gagal']))
                    <details class="mt-3" open>
                        <summary class="cursor-pointer font-medium">Penugasan yang belum terjadwal</summary>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-xs">
                            @foreach ($r['gagal'] as [$nama, $alasan])
                                <li><b>{{ $nama }}</b>: {{ $alasan }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
                @if (count($r['peringatan']))
                    <details class="mt-3">
                        <summary class="cursor-pointer font-medium">{{ count($r['peringatan']) }} catatan untuk diperiksa</summary>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-xs">
                            @foreach ($r['peringatan'] as $w)<li>{{ $w }}</li>@endforeach
                        </ul>
                    </details>
                @endif
            </div>
        @endif

        <div class="mb-6 grid gap-3 sm:grid-cols-3">
            <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Total penugasan</p><p class="text-2xl font-bold text-[color:var(--tema-utama)]">{{ $statistik['total'] }}</p></div>
            <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Belum dijadwalkan</p><p class="text-2xl font-bold text-[color:var(--tema-utama)]">{{ $statistik['belum'] }}</p></div>
            <div class="rounded-xl bg-white p-4 shadow-sm"><p class="text-xs uppercase text-slate-500">Draft otomatis</p><p class="text-2xl font-bold text-[color:var(--tema-utama)]">{{ $statistik['draft_otomatis'] }}</p></div>
        </div>

        @if ($statistik['total'] === 0)
            <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                Belum ada penugasan pada periode ini. <a href="{{ route('admin.penugasan.create') }}" class="font-medium underline">Buat penugasan</a> terlebih dahulu; penjadwalan otomatis hanya menjadwalkan penugasan.
            </div>
        @endif

        <form method="POST" action="{{ route('admin.otomatis.pratinjau') }}" class="max-w-3xl space-y-6 rounded-xl bg-white p-6 shadow-sm">
            @csrf

            <div class="rounded-lg bg-slate-50 p-3 text-xs text-slate-600">
                Algoritma: <b>CSP</b> dengan <b>backtracking</b>, urutan variabel <b>MRV</b> (penugasan dengan pilihan waktu paling sedikit dijadwalkan lebih dulu), dan <b>forward checking</b>.
                Jadwal yang sudah ada tidak diubah. Hasil hanya disimpan setelah Anda menekan <i>Terapkan</i> pada halaman pratinjau.
            </div>

            <fieldset>
                <legend class="mb-2 text-sm font-medium text-slate-700">Cakupan semester <span class="font-normal text-slate-500">(kosong = semua)</span></legend>
                <div class="flex flex-wrap gap-3">
                    @foreach (range(1, 8) as $s)
                        <label class="inline-flex items-center gap-1.5 text-sm text-slate-700">
                            <input type="checkbox" name="semester[]" value="{{ $s }}" @checked(in_array($s, array_map('intval', (array) old('semester', [])), true))
                                   class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]"> {{ $s }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <fieldset>
                <legend class="mb-2 text-sm font-medium text-slate-700">Hari yang dipakai <span class="font-normal text-slate-500">(kosong = semua hari aktif)</span></legend>
                <div class="flex flex-wrap gap-3">
                    @foreach (\App\Models\Jadwal::HARI as $no => $nama)
                        <label class="inline-flex items-center gap-1.5 text-sm text-slate-700">
                            <input type="checkbox" name="hari[]" value="{{ $no }}" @checked(in_array($no, array_map('intval', (array) old('hari', [])), true))
                                   class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]"> {{ $nama }}
                        </label>
                    @endforeach
                </div>
            </fieldset>

            <div class="space-y-3">
                <x-ui.centang name="hindari_sabtu" label="Hindari hari Sabtu bila masih ada pilihan lain" :checked="$opsi['hindari_sabtu']" />
                <x-ui.centang name="hanya_terverifikasi" label="Hanya jadwalkan penugasan yang sudah terverifikasi" :checked="$opsi['hanya_terverifikasi']" />
                <x-ui.centang name="jadwal_ulang" label="Susun ulang draft otomatis sebelumnya (jadwal terkunci, manual, atau yang sudah diproses tidak disentuh)" :checked="$opsi['jadwal_ulang']" />
            </div>

            <details class="rounded-lg border border-slate-200 p-3">
                <summary class="cursor-pointer text-sm font-medium text-slate-700">Pengaturan lanjutan</summary>
                <div class="mt-3 grid gap-4 sm:grid-cols-3">
                    <x-ui.field name="maks_detik" label="Batas waktu (detik)" type="number" min="1" max="120" :value="$opsi['maks_detik']" />
                    <x-ui.field name="maks_mundur" label="Anggaran mundur" type="number" min="0" max="50000" :value="$opsi['maks_mundur']" hint="Jumlah percobaan backtracking sebelum buntu dilewati." />
                    <x-ui.field name="seed" label="Variasi (seed)" type="number" min="0" max="999999" :value="$opsi['seed']" hint="0 = hasil selalu sama. Ubah untuk mencoba susunan lain." />
                </div>
            </details>

            <div class="flex gap-2">
                <x-ui.tombol type="submit">Lihat Pratinjau</x-ui.tombol>
                <x-ui.tombol :href="route('admin.jadwal.index')" varian="garis">Daftar Jadwal</x-ui.tombol>
            </div>
        </form>
    @endif
</x-app-layout>
