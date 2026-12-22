<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Jadwal</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Jadwal</h1></x-slot>

    @php
        $konfigurasi = [
            'urlCek'       => route('admin.jadwal.cek'),
            'jadwalId'     => $item?->id,
            'penugasan_id' => (string) old('penugasan_id', $penugasanDipilih ?? ''),
            'hari'         => (string) old('hari', $item?->hari ?? ''),
            'jam_mulai'    => (string) old('jam_mulai', $item ? substr($item->jam_mulai, 0, 5) : ''),
            'ruangan_id'   => (string) old('ruangan_id', $item?->ruangan_id ?? ''),
            'hasilAwal'    => session('hasil_cek'),
        ];
    @endphp

    <script>
        // Pemeriksaan bentrok langsung: setiap perubahan isian dikirim ke server (tanpa menyimpan).
        window.jadwalForm = function (cfg) {
            return {
                f: { penugasan_id: cfg.penugasan_id, hari: cfg.hari, jam_mulai: cfg.jam_mulai, ruangan_id: cfg.ruangan_id },
                hasil: cfg.hasilAwal,
                memuat: false,
                timer: null,
                init() {
                    ['f.penugasan_id', 'f.hari', 'f.jam_mulai', 'f.ruangan_id'].forEach(k => this.$watch(k, () => this.tunda()));
                    this.cek();
                },
                tunda() { clearTimeout(this.timer); this.timer = setTimeout(() => this.cek(), 350); },
                async cek() {
                    if (!this.f.penugasan_id || !this.f.hari || !this.f.jam_mulai) { this.hasil = null; return; }
                    this.memuat = true;
                    try {
                        const r = await fetch(cfg.urlCek, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json',
                                       'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ ...this.f, jadwal_id: cfg.jadwalId }),
                        });
                        this.hasil = r.ok ? await r.json() : null;
                    } catch (e) { this.hasil = null; }
                    this.memuat = false;
                },
                get adaBentrok() { return this.hasil && this.hasil.bentrok.length > 0; },
                get adaPeringatan() { return this.hasil && this.hasil.peringatan.length > 0; },
            };
        };
    </script>

    <form method="POST" action="{{ $item ? route('admin.jadwal.update', $item) : route('admin.jadwal.store') }}"
          x-data="jadwalForm(@js($konfigurasi))"
          class="max-w-3xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        @error('jadwal')
            <div class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800">{{ $message }}</div>
        @enderror

        <div class="grid gap-4 sm:grid-cols-2">
            @if ($item)
                <input type="hidden" name="penugasan_id" value="{{ $item->penugasan_id }}">
                <div class="sm:col-span-2">
                    <p class="mb-1 text-sm font-medium text-slate-700">Penugasan</p>
                    <p class="rounded-lg bg-slate-50 px-3 py-2 text-sm">{{ $opsiPenugasan[$item->penugasan_id] }}</p>
                </div>
            @else
                <x-ui.select name="penugasan_id" label="Penugasan (mata kuliah - dosen - kelas)" x-model="f.penugasan_id"
                             :options="$opsiPenugasan" :selected="$penugasanDipilih" placeholder="Pilih penugasan yang belum dijadwalkan" required class="sm:col-span-2"
                             hint="Hanya penugasan yang belum memiliki jadwal yang tampil. Buat penugasan di menu Penugasan." />
            @endif

            <x-ui.select name="hari" label="Hari" x-model="f.hari" :options="$opsiHari" :selected="$item?->hari" placeholder="Pilih hari" required />
            <div>
                <x-ui.field name="jam_mulai" label="Jam mulai" type="time" x-model="f.jam_mulai" list="slot-jam" step="60"
                            :value="$item ? substr($item->jam_mulai, 0, 5) : null" required />
                <datalist id="slot-jam">
                    @foreach ($slotJam as $slot)<option value="{{ $slot }}">@endforeach
                </datalist>
            </div>
            <x-ui.select name="ruangan_id" label="Ruangan" x-model="f.ruangan_id" :options="$opsiRuangan" :selected="$item?->ruangan_id" placeholder="Pilih ruangan" required />
            <div class="self-end rounded-lg bg-slate-50 px-3 py-2 text-sm">
                <span class="text-slate-500">Jam selesai (otomatis dari SKS):</span>
                <span class="font-semibold text-[color:var(--tema-utama)]" x-text="hasil && hasil.jam_selesai ? hasil.jam_selesai : '-'"></span>
            </div>
        </div>

        {{-- Hasil pemeriksaan --}}
        <div class="space-y-2" aria-live="polite">
            <p x-show="memuat" class="text-xs text-slate-400">Memeriksa bentrok...</p>

            <template x-if="hasil && hasil.bentrok.length">
                <div class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-800">
                    <p class="font-semibold">Bentrok - jadwal tidak dapat disimpan</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5">
                        <template x-for="b in hasil.bentrok" :key="b.pesan"><li x-text="b.pesan"></li></template>
                    </ul>
                </div>
            </template>

            <template x-if="hasil && hasil.peringatan.length">
                <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900">
                    <p class="font-semibold">Peringatan</p>
                    <ul class="mt-1 list-disc space-y-1 pl-5">
                        <template x-for="b in hasil.peringatan" :key="b.pesan"><li x-text="b.pesan"></li></template>
                    </ul>
                    <label class="mt-2 inline-flex items-center gap-2">
                        <input type="checkbox" name="abaikan_peringatan" value="1" class="rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]" @checked(old('abaikan_peringatan'))>
                        Tetap simpan meskipun ada peringatan
                    </label>
                </div>
            </template>

            <p x-show="hasil && !hasil.bentrok.length && !hasil.peringatan.length" x-cloak
               class="rounded-lg border border-green-300 bg-green-50 p-3 text-sm text-green-800">Tidak ada bentrok. Jadwal siap disimpan.</p>
        </div>

        <div>
            <label for="catatan" class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
            <textarea id="catatan" name="catatan" rows="2" class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">{{ old('catatan', $item?->catatan) }}</textarea>
        </div>

        <div class="flex gap-2">
            <x-ui.tombol type="submit" ::disabled="adaBentrok" ::class="adaBentrok ? 'opacity-50 cursor-not-allowed' : ''">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.jadwal.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
