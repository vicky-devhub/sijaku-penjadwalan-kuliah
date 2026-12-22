<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Mata Kuliah</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Mata Kuliah</h1></x-slot>

    <form method="POST" action="{{ $item ? route('admin.mata-kuliah.update', $item) : route('admin.mata-kuliah.store') }}"
          class="max-w-3xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field name="nama" label="Nama mata kuliah" :value="$item?->nama" required maxlength="150" class="sm:col-span-2" />
            <x-ui.field name="kode" label="Kode mata kuliah" :value="$item?->kode" maxlength="20" hint="PDF jadwal tidak memuat kode. Isi bila sudah ada." />
            <x-ui.field name="sks" label="SKS (1 SKS = 50 menit)" type="number" min="1" max="6" :value="$item?->sks" required />
            <x-ui.select name="jenis_ruangan" label="Jenis ruangan yang dibutuhkan" :options="['kelas' => 'Ruang kelas', 'lab' => 'Laboratorium']" :selected="$item?->jenis_ruangan ?? 'kelas'" required />
            <x-ui.select name="agama_khusus" label="Khusus agama (opsional)" :options="['islam' => 'Islam', 'protestan' => 'Protestan', 'katolik' => 'Katolik', 'hindu' => 'Hindu']" :selected="$item?->agama_khusus" placeholder="Bukan mata kuliah agama"
                          hint="Mahasiswa hanya melihat mata kuliah agama sesuai agamanya." />
            <x-ui.select name="status_verifikasi" label="Status verifikasi" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" :selected="$item?->status_verifikasi ?? 'terverifikasi'" required />
            <x-ui.centang name="wajib" label="Mata kuliah wajib" :checked="$item?->wajib ?? true" class="self-end" />
            <div class="sm:col-span-2">
                <label for="catatan" class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                <textarea id="catatan" name="catatan" rows="3" class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">{{ old('catatan', $item?->catatan) }}</textarea>
                @error('catatan')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.mata-kuliah.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
