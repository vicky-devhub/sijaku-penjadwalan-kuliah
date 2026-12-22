<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Penugasan</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Penugasan</h1></x-slot>

    @php $kelasDipilih = array_map('intval', (array) old('kelas_ids', $item?->kelas->pluck('id')->all() ?? [])); @endphp

    <form method="POST" action="{{ $item ? route('admin.penugasan.update', $item) : route('admin.penugasan.store') }}"
          class="max-w-3xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif
        <input type="hidden" name="tahun_akademik_id" value="{{ $ta->id }}">

        <p class="text-sm text-slate-600">Periode: <span class="font-semibold text-[color:var(--tema-utama)]">{{ $ta->nama_lengkap }}</span></p>

        @if ($item && $item->jadwal()->whereNull('simulasi_id')->exists())
            <div class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-xs text-amber-900">
                Penugasan ini sudah dijadwalkan, sehingga mata kuliah, dosen, SKS, dan kelas tidak dapat diubah. Hapus jadwalnya dulu bila perlu.
            </div>
        @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.select name="mata_kuliah_id" label="Mata kuliah" :options="$opsiMk" :selected="$item?->mata_kuliah_id" placeholder="Pilih mata kuliah" required class="sm:col-span-2" />
            <x-ui.select name="dosen_id" label="Dosen pengampu" :options="$opsiDosen" :selected="$item?->dosen_id" placeholder="Belum ada pengampu"
                          hint="Dosen berbeda untuk tiap kelas berarti penugasan terpisah." class="sm:col-span-2" />

            <div class="sm:col-span-2">
                <label for="kelas_ids" class="mb-1 block text-sm font-medium text-slate-700">Kelas <span class="text-red-500">*</span></label>
                <select id="kelas_ids" name="kelas_ids[]" multiple size="12"
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                    @foreach ($kelasPerSemester as $angka => $kelasList)
                        <optgroup label="Semester {{ $angka }}">
                            @foreach ($kelasList as $k)
                                <option value="{{ $k->id }}" @selected(in_array($k->id, $kelasDipilih, true))>{{ $k->kode }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">Tahan Ctrl (Windows) atau Cmd (Mac) untuk memilih beberapa kelas, misalnya kelas gabungan Agama.</p>
                @error('kelas_ids')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                @error('kelas_ids.*')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>

            <x-ui.field name="label" label="Label (opsional)" :value="$item?->label" maxlength="120" placeholder="ISLAM 1A (Gab. A - B)" />
            <x-ui.field name="sks_override" label="SKS khusus (opsional)" type="number" min="1" max="6" :value="$item?->sks_override" hint="Isi hanya bila berbeda dari SKS mata kuliah." />
            <x-ui.select name="status_verifikasi" label="Status verifikasi" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" :selected="$item?->status_verifikasi ?? 'terverifikasi'" required />
            <div class="sm:col-span-2">
                <label for="catatan" class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                <textarea id="catatan" name="catatan" rows="2" class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">{{ old('catatan', $item?->catatan) }}</textarea>
            </div>
        </div>

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.penugasan.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
