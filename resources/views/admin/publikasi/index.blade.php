<x-app-layout>
    <x-slot name="title">Publikasi Jadwal</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Publikasi Jadwal</h1></x-slot>

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik aktif." />
    @else
        <p class="mb-4 text-sm text-slate-600">Periode aktif: <strong>{{ $ta->kode }} {{ ucfirst($ta->periode) }}</strong>. Jadwal yang <strong>Published</strong> langsung terlihat oleh dosen dan mahasiswa terkait.</p>

        <form method="GET" class="mb-5 flex flex-wrap items-end gap-3">
            <x-ui.select name="semester" label="Semester" :options="array_combine(range(1, 8), range(1, 8))" placeholder="Semua semester" :selected="$semester" />
            <x-ui.select name="kelas_id" label="Kelas" :options="$kelas" placeholder="Semua kelas" :selected="$kelasId" />
            @if ($statusDipilih)<input type="hidden" name="status" value="{{ $statusDipilih }}">@endif
            <x-ui.tombol type="submit" varian="garis">Terapkan lingkup</x-ui.tombol>
        </form>

        <div class="mb-6 grid grid-cols-2 gap-3 sm:grid-cols-6">
            @foreach ($status as $kode => $label)
                @php
                    $jumlahStatus = $hitung[$kode] ?? 0;
                    $dipilih = $statusDipilih === $kode;
                    // klik kartu yang sedang terbuka menutup daftar; lingkup semester/kelas ikut terbawa
                    $tautan = route('admin.publikasi.index', array_filter(['semester' => $semester, 'kelas_id' => $kelasId, 'status' => $dipilih ? null : $kode])) . ($dipilih ? '' : '#daftar-jadwal');
                    $kelasKartu = 'block rounded-xl bg-white p-4 shadow-sm ' . ($dipilih ? 'ring-2 ring-[color:var(--tema-utama)]' : ($jumlahStatus > 0 ? 'hover:ring-2 hover:ring-slate-300' : 'opacity-70'));
                @endphp
                @if ($jumlahStatus > 0)
                    <a href="{{ $tautan }}" class="{{ $kelasKartu }}" aria-label="{{ $dipilih ? 'Tutup daftar' : 'Lihat daftar' }} jadwal {{ $label }}" @if ($dipilih) aria-current="true" @endif>
                        <div class="text-xs text-slate-500">{{ $label }}</div>
                        <div class="text-2xl font-semibold text-[color:var(--tema-utama)]">{{ $jumlahStatus }}</div>
                    </a>
                @else
                    <div class="{{ $kelasKartu }}">
                        <div class="text-xs text-slate-500">{{ $label }}</div>
                        <div class="text-2xl font-semibold text-[color:var(--tema-utama)]">0</div>
                    </div>
                @endif
            @endforeach
        </div>

        @if ($statusDipilih)
            <div id="daftar-jadwal" class="mb-6 scroll-mt-4 rounded-xl bg-white p-5 shadow-sm">
                <h2 class="text-base font-semibold text-[color:var(--tema-utama)]">Jadwal berstatus {{ $status[$statusDipilih] }}</h2>
                <p class="mt-1 text-sm text-slate-500">Lingkup: {{ $semester ? 'semester '.$semester : 'semua semester' }}, {{ $kelasId ? 'kelas '.($kelas[$kelasId] ?? '-') : 'semua kelas' }}. Hanya untuk dilihat; ubah jadwal lewat tautan Buka.</p>
                @if ($daftar->isEmpty())
                    <p class="mt-3 text-sm text-slate-500">Tidak ada jadwal pada lingkup ini.</p>
                @else
                    <div class="mt-3 overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="text-left text-xs uppercase tracking-wide text-slate-500">
                                <tr><th class="py-2 pr-4">Mata kuliah</th><th class="py-2 pr-4">Dosen</th><th class="py-2 pr-4">Kelas</th><th class="py-2 pr-4">Hari dan jam</th><th class="py-2 pr-4">Ruangan</th><th class="py-2"></th></tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($daftar as $j)
                                    <tr>
                                        <td class="py-2 pr-4 font-medium">{{ $j->mataKuliah?->nama ?? '-' }}</td>
                                        <td class="py-2 pr-4">{{ $j->dosen?->nama_lengkap ?? '-' }}</td>
                                        <td class="py-2 pr-4">{{ $j->kelas->map(fn ($k) => $k->kode)->implode(', ') ?: '-' }}</td>
                                        <td class="whitespace-nowrap py-2 pr-4">{{ $j->nama_hari }}, {{ substr((string) $j->jam_mulai, 0, 5) }}&ndash;{{ substr((string) $j->jam_selesai, 0, 5) }}</td>
                                        <td class="py-2 pr-4">{{ $j->ruangan?->nama ?? '-' }}</td>
                                        <td class="whitespace-nowrap py-2 text-right"><a href="{{ route('admin.jadwal.edit', $j) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Buka</a></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
                @endif
            </div>
        @endif

        <div class="mb-4 rounded-xl bg-white p-5 shadow-sm">
            <h2 class="text-base font-semibold text-[color:var(--tema-utama)]">Ajukan persetujuan</h2>
            <p class="mt-1 text-sm text-slate-500">Jadwal baru dapat dipublikasikan setelah <strong>Ketua Program Studi</strong> menyetujui. Seluruh jadwal Draft dan Under Review satu semester diajukan sekaligus; jadwal yang sedang diajukan tidak dapat diubah.</p>
            <form method="POST" action="{{ route('admin.publikasi.ajukan') }}" class="mt-3 flex flex-wrap items-end gap-3" data-konfirmasi="Ajukan jadwal semester ini ke Ketua Program Studi?">
                @csrf
                <x-ui.select name="semester" label="Semester" :options="array_combine(range(1, 8), range(1, 8))" placeholder="Pilih semester" :selected="$semester" />
                <label class="text-sm"><span class="mb-1 block text-slate-600">Catatan (opsional)</span><input type="text" name="catatan" maxlength="500" class="w-72 rounded-lg border-slate-300 text-sm"></label>
                <x-ui.tombol type="submit" varian="garis">Ajukan</x-ui.tombol>
            </form>
            @if ($siapDiajukan !== null)<p class="mt-2 text-xs text-slate-500">Semester {{ $semester }}: {{ $siapDiajukan }} jadwal siap diajukan.</p>@endif

            @if ($pengajuan->isNotEmpty())
                <table class="mt-4 w-full text-sm">
                    <thead><tr class="border-b text-left text-xs uppercase text-slate-500"><th class="py-1">Semester</th><th>Jadwal</th><th>Status</th><th>Catatan keputusan</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($pengajuan as $p)
                            <tr class="border-b border-slate-100">
                                <td class="py-1">{{ $p->semester }}</td>
                                <td>{{ $p->jumlah_jadwal }}</td>
                                <td>{{ $p->label_status }}@if ($p->nama_pemutus) <span class="text-slate-500">({{ $p->nama_pemutus }})</span>@endif</td>
                                <td class="text-slate-600">{{ $p->catatan_putusan ?: '-' }}</td>
                                <td class="space-x-3 whitespace-nowrap text-right">
                                    <a href="{{ route('admin.publikasi.pengajuan', $p) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Lihat</a>
                                    @if ($p->status === 'menunggu')
                                        <form method="POST" action="{{ route('admin.publikasi.batal', $p) }}" class="inline" data-konfirmasi="Batalkan pengajuan ini? Jadwal kembali ke Draft.">@csrf @method('PATCH')<button class="text-sm font-medium text-red-700 hover:underline">Batalkan</button></form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            @php
                $aksi = [
                    'terbitkan' => ['Publikasikan', 'Approved menjadi Published (terlihat oleh dosen dan mahasiswa).', ($hitung['approved'] ?? 0), 'emas'],
                    'cabut'     => ['Cabut publikasi', 'Published kembali menjadi Draft (versi bertambah) agar dapat diperbaiki.', ($hitung['published'] ?? 0), 'bahaya'],
                ];
            @endphp
            @foreach ($aksi as $kode => [$judul, $uraian, $jumlah, $varian])
                <form method="POST" action="{{ route('admin.publikasi.proses') }}" class="rounded-xl bg-white p-5 shadow-sm"
                      data-konfirmasi="{{ $judul }} {{ $jumlah }} jadwal pada lingkup ini?">
                    @csrf
                    <input type="hidden" name="aksi" value="{{ $kode }}">
                    <input type="hidden" name="semester" value="{{ $semester }}">
                    <input type="hidden" name="kelas_id" value="{{ $kelasId }}">
                    <h2 class="text-base font-semibold text-[color:var(--tema-utama)]">{{ $judul }}</h2>
                    <p class="mt-1 min-h-[3rem] text-sm text-slate-500">{{ $uraian }}</p>
                    <p class="my-3 text-sm"><strong>{{ $jumlah }}</strong> jadwal memenuhi syarat</p>
                    <x-ui.tombol type="submit" :varian="$varian" :disabled="$jumlah === 0">{{ $judul }}</x-ui.tombol>
                </form>
            @endforeach
        </div>
    @endif
</x-app-layout>
