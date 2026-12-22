<x-app-layout>
    <x-slot name="title">Dashboard Dosen</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Dashboard Dosen</h1>
            <p class="text-sm text-slate-500">Periode aktif: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta?->nama_lengkap ?? 'belum diatur' }}</span></p>
        </div>
    </x-slot>

    <div class="mb-6 rounded-xl border-l-4 border-[color:var(--tema-aksen)] bg-white p-6 shadow-sm">
        <p class="text-sm text-slate-500">Selamat datang,</p>
        <p class="text-xl font-semibold">{{ $dosen?->nama_lengkap ?? auth()->user()->name }}</p>
        @if ($dosen?->nidn)<p class="text-sm text-slate-500">NIDN: {{ $dosen->nidn }}</p>@endif
    </div>

    @if (! $ada)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            Akun Anda belum ditautkan ke data dosen, sehingga jadwal mengajar belum dapat ditampilkan. Silakan hubungi administrator program studi.
        </div>
    @else
        <x-jadwal.kartu :ringkasan="$ringkasan" label-hari="Hari mengajar" />

        @if ($ringkasan['sesi'] === 0)
            <div class="mt-6 rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
                Belum ada jadwal mengajar yang dipublikasikan untuk periode ini. Jadwal akan tampil di sini setelah dipublikasikan oleh administrator.
            </div>
        @endif

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <section>
                    <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Jadwal hari ini ({{ \App\Models\Jadwal::HARI[$sekarang->dayOfWeekIso] ?? 'Minggu' }})</h2>
                    @if ($hariIni->isEmpty())
                        <x-ui.kosong pesan="Tidak ada jadwal mengajar hari ini." />
                    @else
                        <div class="space-y-2">
                            @foreach ($hariIni as $j)<x-jadwal.sesi-ringkas :jadwal="$j" kolom="kelas" />@endforeach
                        </div>
                    @endif
                </section>

                @if ($berikutnya)
                    <section>
                        <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">{{ $berikutnya['hari_ini'] ? 'Berikutnya hari ini' : 'Jadwal berikutnya' }}</h2>
                        <x-jadwal.sesi-ringkas :jadwal="$berikutnya['jadwal']" kolom="kelas" />
                    </section>
                @endif

                <x-ui.tombol :href="route('dosen.jadwal.index')" varian="garis">Lihat seluruh jadwal mengajar</x-ui.tombol>
            </div>

            <aside>
                <div class="mb-2 flex items-center justify-between">
                    <h2 class="text-sm font-semibold text-[color:var(--tema-utama)]">Pengumuman terbaru</h2>
                    <a href="{{ route('dosen.pengumuman.index') }}" class="text-xs font-medium text-[color:var(--tema-utama)] hover:underline">Semua</a>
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
