<x-app-layout>
    <x-slot name="title">Dashboard Mahasiswa</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Dashboard Mahasiswa</h1>
            <p class="text-sm text-slate-500">Periode aktif: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta?->nama_lengkap ?? 'belum diatur' }}</span></p>
        </div>
    </x-slot>

    <div class="mb-6 rounded-xl border-l-4 border-[color:var(--tema-aksen)] bg-white p-6 shadow-sm">
        <p class="text-sm text-slate-500">Selamat datang,</p>
        <p class="text-xl font-semibold">{{ $mhs?->nama ?? auth()->user()->name }}</p>
        <p class="text-sm text-slate-500">NIM: {{ $mhs?->nim ?? auth()->user()->username }}
            @if ($mhs?->kelas) &middot; Kelas {{ $mhs->kelas->kode }} @endif
        </p>
    </div>

    @if (! $ada)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            Akun Anda belum ditautkan ke data mahasiswa, sehingga jadwal kuliah belum dapat ditampilkan. Silakan hubungi administrator program studi.
        </div>
    @else
        @if (! $mhs->kelas_id)
            <div class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                Anda belum ditempatkan pada sebuah kelas, sehingga jadwal belum dapat ditampilkan. Silakan hubungi administrator program studi.
            </div>
        @endif
        @if ($perluAgama)
            <div class="mb-6 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
                Agama pada profil Anda belum diisi atau tidak tercantum, sehingga mata kuliah Agama tidak ditampilkan. Hubungi administrator untuk melengkapi data.
            </div>
        @endif

        <x-jadwal.kartu :ringkasan="$ringkasan" label-hari="Hari kuliah" />

        @if ($ringkasan['sesi'] === 0 && $mhs->kelas_id)
            <div class="mt-6 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
                Belum ada jadwal kuliah yang dipublikasikan untuk kelas Anda pada periode ini.
            </div>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <section>
                    <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Jadwal hari ini ({{ \App\Models\Jadwal::HARI[$sekarang->dayOfWeekIso] ?? 'Minggu' }})</h2>
                    @if ($hariIni->isEmpty())
                        <x-ui.kosong pesan="Tidak ada kuliah hari ini." />
                    @else
                        <div class="space-y-2">
                            @foreach ($hariIni as $j)<x-jadwal.sesi-ringkas :jadwal="$j" kolom="dosen" />@endforeach
                        </div>
                    @endif
                </section>

                @if ($berikutnya)
                    <section>
                        <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">{{ $berikutnya['hari_ini'] ? 'Berikutnya hari ini' : 'Kuliah berikutnya' }}</h2>
                        <x-jadwal.sesi-ringkas :jadwal="$berikutnya['jadwal']" kolom="dosen" />
                    </section>
                @endif

                <x-ui.tombol :href="route('mahasiswa.jadwal.index')" varian="garis">Lihat seluruh jadwal kuliah</x-ui.tombol>
            </div>

            <aside>
                <div class="mb-2 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-[color:var(--tema-utama)]">Pengumuman terbaru</h2>
                    <a href="{{ route('mahasiswa.pengumuman.index') }}" class="text-xs font-medium text-[color:var(--tema-utama)] hover:underline">Semua</a>
                </div>
                @if ($pengumuman->isEmpty())
                    <x-ui.kosong pesan="Belum ada pengumuman." />
                @else
                    <x-jadwal.pengumuman :daftar="$pengumuman" :ringkas="true" />
                @endif
            </aside>
        </div>
    @endif
</x-app-layout>
