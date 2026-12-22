<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Tahun Akademik</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Tahun Akademik</h1></x-slot>

    <form method="POST" action="{{ $item ? route('admin.tahun-akademik.update', $item) : route('admin.tahun-akademik.store') }}"
          class="max-w-2xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field name="kode" label="Tahun akademik" :value="$item?->kode" placeholder="2026/2027" required maxlength="9" />
            <x-ui.select name="periode" label="Periode" :options="['ganjil' => 'Ganjil', 'genap' => 'Genap']" :selected="$item?->periode" placeholder="Pilih periode" required />
            <x-ui.field name="tanggal_mulai" label="Tanggal mulai" type="date" :value="$item?->tanggal_mulai?->format('Y-m-d')" />
            <x-ui.field name="tanggal_selesai" label="Tanggal selesai" type="date" :value="$item?->tanggal_selesai?->format('Y-m-d')" />
        </div>
        <x-ui.centang name="is_aktif" label="Jadikan periode aktif" :checked="$item?->is_aktif ?? false"
                      hint="Periode aktif lain otomatis dinonaktifkan." />

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.tahun-akademik.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
