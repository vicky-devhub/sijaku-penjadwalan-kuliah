<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Kelas</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Kelas</h1></x-slot>

    <form method="POST" action="{{ $item ? route('admin.kelas.update', $item) : route('admin.kelas.store') }}"
          x-data="{ tipe: @js(old('tipe', $item?->tipe ?? 'reguler')) }"
          class="max-w-3xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.select name="semester_id" label="Semester" :options="$opsiSemester" :selected="$item?->semester_id" placeholder="Pilih semester" required class="sm:col-span-2" />
            <x-ui.field name="kode" label="Kode kelas" :value="$item?->kode" placeholder="3A, 5 JAR 1, 7 GAB 2 MUL" required maxlength="40" />
            <x-ui.field name="nama" label="Nama kelas" :value="$item?->nama" placeholder="Informatika 3A" required maxlength="80" />
            <x-ui.select name="tipe" label="Tipe kelas" x-model="tipe" :options="['reguler' => 'Reguler (semester 1 sampai 3)', 'konsentrasi' => 'Konsentrasi (semester 5)', 'gabungan' => 'Gabungan (semester 4, 6, 7)']" :selected="$item?->tipe ?? 'reguler'" required />
            <x-ui.field name="jumlah_mhs" label="Jumlah mahasiswa (perkiraan)" type="number" min="0" max="500" :value="$item?->jumlah_mhs" />

            <template x-if="tipe !== 'reguler'">
                <div class="grid gap-4 sm:col-span-2 sm:grid-cols-2">
                    <x-ui.select name="konsentrasi" label="Konsentrasi" :options="$opsiKonsentrasi" :selected="$item?->konsentrasi" placeholder="Pilih konsentrasi" />
                    <x-ui.field name="kelompok" label="Nomor kelompok" type="number" min="1" max="20" :value="$item?->kelompok" />
                </div>
            </template>

            <x-ui.select name="ruang_tetap_id" label="Ruang tetap (opsional)" :options="$opsiRuangan" :selected="$item?->ruang_tetap_id" placeholder="Tidak ada" />
            <x-ui.select name="status_verifikasi" label="Status verifikasi" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" :selected="$item?->status_verifikasi ?? 'terverifikasi'" required />
            <div class="sm:col-span-2">
                <label for="catatan" class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                <textarea id="catatan" name="catatan" rows="2" class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">{{ old('catatan', $item?->catatan) }}</textarea>
                @error('catatan')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.kelas.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
