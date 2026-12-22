<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Ruangan</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Ruangan</h1></x-slot>

    <form method="POST" action="{{ $item ? route('admin.ruangan.update', $item) : route('admin.ruangan.store') }}"
          class="max-w-2xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field name="kode" label="Kode" :value="$item?->kode" placeholder="LAB3, B7, H1" required maxlength="20"
                        hint="Spasi dihapus dan huruf dibesarkan otomatis (LAB 3 menjadi LAB3)." />
            <x-ui.field name="nama" label="Nama" :value="$item?->nama" placeholder="Laboratorium 3" required maxlength="60" />
            <x-ui.select name="jenis" label="Jenis" :options="['kelas' => 'Ruang kelas', 'lab' => 'Laboratorium']" :selected="$item?->jenis ?? 'kelas'" required />
            <x-ui.field name="kapasitas" label="Kapasitas (orang)" type="number" min="1" max="1000" :value="$item?->kapasitas" />
            <x-ui.select name="status_verifikasi" label="Status verifikasi" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" :selected="$item?->status_verifikasi ?? 'terverifikasi'" required />
        </div>
        <x-ui.centang name="is_aktif" label="Ruangan aktif (dapat dipakai penjadwalan)" :checked="$item?->is_aktif ?? true" />

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.ruangan.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
