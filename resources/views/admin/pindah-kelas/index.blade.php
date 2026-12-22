<x-app-layout>
    <x-slot name="title">Pindah Kelas Mahasiswa</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Pindah Kelas Mahasiswa</h1>
            <p class="text-sm text-slate-500">Periode aktif: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $aktif?->nama_lengkap ?? 'belum diatur' }}</span></p>
        </div>
    </x-slot>

    @if (! $aktif)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">Aktifkan tahun akademik baru lebih dulu pada menu Tahun Akademik.</div>
    @else
        <p class="mb-4 max-w-3xl text-sm text-slate-600">
            Gunakan halaman ini saat periode baru dimulai. Pilih kelas asal, centang mahasiswa yang ikut, lalu pilih kelas tujuan pada periode aktif.
            Kelas lama tidak hilang: tetap tercatat pada riwayat kelas sehingga mahasiswa masih dapat melihat jadwal periode sebelumnya.
        </p>

        <form method="GET" class="mb-4 flex flex-wrap gap-2">
            <x-ui.filter-select name="asal" :options="$opsiAsal" placeholder="Pilih kelas asal" />
            <x-ui.tombol type="submit" varian="garis">Tampilkan mahasiswa</x-ui.tombol>
        </form>

        @if ($asal)
            @if ($daftar->isEmpty())
                <x-ui.kosong pesan="Tidak ada mahasiswa yang kelas utamanya {{ $asal->kode }}." />
            @else
                <form method="POST" action="{{ route('admin.pindah-kelas.proses') }}" class="space-y-4"
                      x-data="{ semua: true }">
                    @csrf
                    <input type="hidden" name="asal" value="{{ $asal->id }}">

                    <div class="max-w-xl">
                        <label for="tujuan" class="mb-1 block text-sm font-medium text-slate-700">Kelas tujuan (periode aktif)</label>
                        <select id="tujuan" name="tujuan" required class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                            <option value="">Pilih kelas tujuan</option>
                            @foreach ($opsiTujuan as $id => $teks)
                                <option value="{{ $id }}" @selected((string) old('tujuan') === (string) $id)>{{ $teks }}</option>
                            @endforeach
                        </select>
                        @error('tujuan')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        @error('mahasiswa')<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <label class="flex items-center gap-2 text-sm text-slate-700">
                        <input type="hidden" name="kosongkan_tambahan" value="0">
                        <input type="checkbox" name="kosongkan_tambahan" value="1" checked class="rounded border-slate-300">
                        Kosongkan kelas tambahan dari periode lama
                    </label>

                    <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
                        <table class="min-w-full divide-y divide-slate-200 text-sm">
                            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-3">
                                        <input type="checkbox" checked x-model="semua"
                                               @change="document.querySelectorAll('.pilih-mhs').forEach(c => c.checked = $event.target.checked)"
                                               class="rounded border-slate-300" aria-label="Pilih semua">
                                    </th>
                                    <th class="px-4 py-3">NIM</th><th class="px-4 py-3">Nama</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($daftar as $m)
                                    <tr>
                                        <td class="px-4 py-2"><input type="checkbox" name="mahasiswa[]" value="{{ $m->id }}" checked class="pilih-mhs rounded border-slate-300"></td>
                                        <td class="px-4 py-2 font-medium">{{ $m->nim }}</td>
                                        <td class="px-4 py-2">{{ $m->nama }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <x-ui.tombol type="submit">Pindahkan mahasiswa terpilih</x-ui.tombol>
                </form>
            @endif
        @endif
    @endif
</x-app-layout>
