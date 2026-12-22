<x-app-layout>
    <x-slot name="title">Detail Dosen</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item->nama_lengkap }}</h1>
            <div class="flex gap-2">
                <x-ui.tombol :href="route('admin.dosen.edit', $item)">Ubah</x-ui.tombol>
                <x-ui.tombol :href="route('admin.dosen.index')" varian="garis">Kembali</x-ui.tombol>
            </div>
        </div>
    </x-slot>

    <div class="max-w-3xl space-y-4">
        <dl class="space-y-3 rounded-xl bg-white p-6 text-sm shadow-sm">
            <div class="flex justify-between gap-4"><dt class="text-slate-500">NIDN</dt><dd>{{ $item->nidn ?? '-' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Email</dt><dd>{{ $item->email ?? '-' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">No. HP</dt><dd>{{ $item->no_hp ?? '-' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Kategori</dt><dd>{{ $item->label_kategori ?? 'Belum diisi' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Kualifikasi</dt><dd>{{ $item->kualifikasi ?? '-' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Kode status kepegawaian</dt><dd>{{ $item->kode_status ?? '-' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Jabatan fungsional</dt><dd>{{ $item->jabatan_fungsional ?? '-' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Jabatan struktural</dt><dd>{{ $item->jabatanStruktural?->nama ?? '-' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">SKS wajib</dt>
                <dd>{{ $item->sks_wajib }} SKS
                    @if ($item->sks_wajib_khusus !== null)<span class="text-xs text-slate-500">(khusus{{ $item->alasan_sks_khusus ? ': '.$item->alasan_sks_khusus : '' }})</span>@endif</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Akun login</dt>
                <dd>{{ $item->user ? $item->user->username . ($item->user->is_aktif ? ' (aktif)' : ' (nonaktif)') : 'Belum ada' }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Verifikasi</dt><dd><x-ui.verifikasi :status="$item->status_verifikasi" /></dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Penugasan</dt><dd>{{ $item->penugasan_count }}</dd></div>
            <div class="flex justify-between gap-4"><dt class="text-slate-500">Sesi jadwal</dt><dd>{{ $item->jadwal_count }}</dd></div>
            @if ($item->catatan)
                <div><dt class="text-slate-500">Catatan</dt><dd class="mt-1 whitespace-pre-line">{{ $item->catatan }}</dd></div>
            @endif
        </dl>

        <section class="space-y-3 rounded-xl bg-white p-6 text-sm shadow-sm">
            <div>
                <h2 class="text-base font-semibold text-[color:var(--tema-utama)]">Beban mengajar di luar jadwal prodi</h2>
                <p class="mt-1 text-xs text-slate-500">Isi bila dosen ini mengajar di prodi lain atau mata kuliah yang tidak ada di jadwal sistem ini. Ikut dihitung pada Rekap SKS Dosen.</p>
            </div>

            @if ($errors->beban->any())
                <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-red-700"><ul class="list-inside list-disc">@foreach ($errors->beban->all() as $pesan)<li>{{ $pesan }}</li>@endforeach</ul></div>
            @endif

            @if ($beban->isNotEmpty())
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200">
                        <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                            <tr><th class="px-3 py-2">Tahun akademik</th><th class="px-3 py-2">Mata kuliah</th><th class="px-3 py-2">Kelas</th><th class="px-3 py-2 text-right">Peserta</th><th class="px-3 py-2 text-right">SKS</th><th class="px-3 py-2">Prodi</th><th class="px-3 py-2 text-right">Aksi</th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($beban as $b)
                                <tr>
                                    <td class="px-3 py-2">{{ $b->tahunAkademik->nama_lengkap }}</td>
                                    <td class="px-3 py-2">{{ $b->mata_kuliah }}</td>
                                    <td class="px-3 py-2">{{ $b->kelas ?? '-' }}</td>
                                    <td class="px-3 py-2 text-right">{{ $b->jumlah_peserta ?? '-' }}</td>
                                    <td class="px-3 py-2 text-right">{{ $b->sks }}</td>
                                    <td class="px-3 py-2">{{ $b->prodi }}</td>
                                    <td class="px-3 py-2 text-right"><x-ui.hapus :action="route('admin.beban-tambahan.destroy', $b)" :pesan="'Hapus beban tambahan '.$b->mata_kuliah.'?'" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p class="text-slate-500">Belum ada beban tambahan.</p>
            @endif

            @php $tambah = old('_aksi') === 'tambah'; $kelasInput = 'w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]'; @endphp
            <form method="POST" action="{{ route('admin.beban-tambahan.store', $item) }}" class="grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-6">
                @csrf
                <input type="hidden" name="_aksi" value="tambah">
                <div class="sm:col-span-2">
                    <label for="bt-ta" class="mb-1 block text-xs font-medium text-slate-700">Tahun akademik *</label>
                    <select id="bt-ta" name="tahun_akademik_id" required class="{{ $kelasInput }}">
                        @foreach ($opsiTa as $id => $nama)<option value="{{ $id }}" @selected((string) ($tambah ? old('tahun_akademik_id') : $taAktif) === (string) $id)>{{ $nama }}</option>@endforeach
                    </select>
                </div>
                <div class="sm:col-span-4">
                    <label for="bt-mk" class="mb-1 block text-xs font-medium text-slate-700">Mata kuliah *</label>
                    <input id="bt-mk" name="mata_kuliah" value="{{ $tambah ? old('mata_kuliah') : '' }}" maxlength="150" required class="{{ $kelasInput }}">
                </div>
                <div class="sm:col-span-2">
                    <label for="bt-kelas" class="mb-1 block text-xs font-medium text-slate-700">Kelas</label>
                    <input id="bt-kelas" name="kelas" value="{{ $tambah ? old('kelas') : '' }}" maxlength="80" class="{{ $kelasInput }}">
                </div>
                <div>
                    <label for="bt-peserta" class="mb-1 block text-xs font-medium text-slate-700">Peserta</label>
                    <input id="bt-peserta" name="jumlah_peserta" type="number" min="0" max="1000" value="{{ $tambah ? old('jumlah_peserta') : '' }}" class="{{ $kelasInput }}">
                </div>
                <div>
                    <label for="bt-sks" class="mb-1 block text-xs font-medium text-slate-700">SKS *</label>
                    <input id="bt-sks" name="sks" type="number" min="1" max="12" value="{{ $tambah ? old('sks') : '' }}" required class="{{ $kelasInput }}">
                </div>
                <div class="sm:col-span-2">
                    <label for="bt-prodi" class="mb-1 block text-xs font-medium text-slate-700">Prodi *</label>
                    <input id="bt-prodi" name="prodi" value="{{ $tambah ? old('prodi') : '' }}" maxlength="60" required placeholder="mis. PASCA PMAT" class="{{ $kelasInput }}">
                </div>
                <div class="sm:col-span-5">
                    <label for="bt-catatan" class="mb-1 block text-xs font-medium text-slate-700">Catatan</label>
                    <input id="bt-catatan" name="catatan" value="{{ $tambah ? old('catatan') : '' }}" maxlength="255" class="{{ $kelasInput }}">
                </div>
                <div class="flex items-end"><x-ui.tombol type="submit">Tambah</x-ui.tombol></div>
            </form>
        </section>

        @if ($mirip->isNotEmpty())
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                <p class="font-semibold">Nama yang sangat mirip</p>
                <ul class="mt-2 space-y-1">
                    @foreach ($mirip as $m)
                        <li><a href="{{ route('admin.dosen.show', $m) }}" class="underline">{{ $m->nama_lengkap }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
</x-app-layout>
