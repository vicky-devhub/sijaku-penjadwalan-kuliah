<x-app-layout>
    <x-slot name="title">Kirim Saran</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Kirim Saran</h1></x-slot>

    <form method="POST" action="{{ route('pimpinan.saran.store') }}" class="max-w-2xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        <p class="text-sm text-slate-500">Saran bersifat pribadi: hanya Anda dan penerima yang dipilih yang dapat melihatnya.</p>

        <x-ui.select name="tujuan" label="Ditujukan kepada" :options="$tujuan" :selected="\App\Models\Saran::TUJUAN_ADMIN" required />

        <x-ui.field name="judul" label="Judul" required maxlength="200" placeholder="Ringkas, misalnya: Usulan penyesuaian jadwal praktikum" />
        <x-ui.select name="kategori" label="Kategori" :options="\App\Models\Saran::KATEGORI" placeholder="Pilih kategori" required />

        <div>
            <label for="isi" class="mb-1 block text-sm font-medium text-slate-700">Isi saran <span class="text-red-500">*</span></label>
            <textarea id="isi" name="isi" rows="8" required minlength="10" maxlength="5000"
                      class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">{{ old('isi') }}</textarea>
            @error('isi')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.select name="dosen_id" label="Terkait dosen (opsional)" :options="$dosen" placeholder="Tidak ada" />
            <x-ui.select name="mata_kuliah_id" label="Terkait mata kuliah (opsional)" :options="$mataKuliah" placeholder="Tidak ada" />
        </div>

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Kirim</x-ui.tombol>
            <x-ui.tombol :href="route('pimpinan.saran.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
