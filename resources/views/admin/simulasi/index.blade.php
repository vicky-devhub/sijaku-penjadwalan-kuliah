<x-app-layout>
    <x-slot name="title">Simulasi Jadwal</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Simulasi Jadwal</h1>
            <p class="text-sm text-slate-500">Periode: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta?->nama_lengkap ?? 'belum diatur' }}</span></p>
        </div>
    </x-slot>

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik aktif. Aktifkan satu periode terlebih dahulu." />
    @else
        <p class="mb-4 text-sm text-slate-600">Simulasi menyusun jadwal otomatis <b>tanpa mengubah jadwal resmi</b>. Buat beberapa varian, bandingkan kualitasnya, optimalkan, lalu terapkan yang terbaik.</p>

        <form method="POST" action="{{ route('admin.simulasi.store') }}" class="mb-8 max-w-3xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
            @csrf
            <h2 class="text-sm font-semibold text-[color:var(--tema-utama)]">Buat simulasi baru</h2>

            <div class="grid gap-4 sm:grid-cols-3">
                <x-ui.field name="nama" label="Nama simulasi" required maxlength="100" placeholder="Rencana ganjil, semester 3 dan 5" class="sm:col-span-2" />
                <x-ui.field name="varian" label="Jumlah varian" type="number" min="1" max="5" :value="1" hint="Tiap varian memakai seed berbeda." />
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
                <x-ui.centang name="hanya_terverifikasi" label="Hanya penugasan yang sudah terverifikasi" :checked="$opsi['hanya_terverifikasi']" />
                <x-ui.centang name="jadwal_ulang" label="Rencanakan penggantian draft otomatis yang ada (baru berlaku saat simulasi diterapkan)" :checked="$opsi['jadwal_ulang']" />
            </div>

            <details class="rounded-lg border border-slate-200 p-3">
                <summary class="cursor-pointer text-sm font-medium text-slate-700">Pengaturan lanjutan</summary>
                <div class="mt-3 grid gap-4 sm:grid-cols-3">
                    <x-ui.field name="maks_detik" label="Batas waktu per varian (detik)" type="number" min="1" max="120" :value="$opsi['maks_detik']" />
                    <x-ui.field name="maks_mundur" label="Anggaran mundur" type="number" min="0" max="50000" :value="$opsi['maks_mundur']" />
                    <x-ui.field name="seed" label="Seed awal" type="number" min="0" max="999999" :value="$opsi['seed']" />
                </div>
            </details>

            <x-ui.tombol type="submit">Buat Simulasi</x-ui.tombol>
        </form>

        <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Daftar simulasi</h2>
        @if ($daftar->isEmpty())
            <x-ui.kosong pesan="Belum ada simulasi pada periode ini." />
        @else
            <form method="GET" action="{{ route('admin.simulasi.bandingkan') }}">
                <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                            <tr><th class="px-4 py-3">Banding</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Cakupan</th><th class="px-4 py-3">Terjadwal</th><th class="px-4 py-3">Skor penalti</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($daftar as $s)
                                @php
                                    $m = $s->metrik ?? [];
                                    $warna = match ($s->status) { 'dipilih' => 'hijau', 'diarsipkan' => 'abu', default => 'biru' };
                                @endphp
                                <tr class="hover:bg-slate-50">
                                    <td class="px-4 py-3"><input type="checkbox" name="ids[]" value="{{ $s->id }}" class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]"></td>
                                    <td class="px-4 py-3 font-medium">{{ $s->nama }}</td>
                                    <td class="px-4 py-3">{{ $s->cakupan }}</td>
                                    <td class="px-4 py-3">{{ $m['berhasil'] ?? 0 }} / {{ $m['total'] ?? 0 }}</td>
                                    <td class="px-4 py-3">{{ $m['kualitas']['skor'] ?? '-' }}</td>
                                    <td class="px-4 py-3"><x-ui.badge :warna="$warna">{{ ucfirst($s->status) }}</x-ui.badge></td>
                                    <td class="px-4 py-3 text-right"><a href="{{ route('admin.simulasi.show', $s) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Buka</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-3"><x-ui.tombol type="submit" varian="garis">Bandingkan yang dicentang (2-5)</x-ui.tombol></div>
            </form>
        @endif
    @endif
</x-app-layout>
