<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Semester</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Semester</h1></x-slot>

    <form method="POST" action="{{ $item ? route('admin.semester.update', $item) : route('admin.semester.store') }}"
          class="max-w-2xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.select name="tahun_akademik_id" label="Tahun akademik" :options="$opsiTa" :selected="$item?->tahun_akademik_id" placeholder="Pilih tahun akademik" required class="sm:col-span-2" />
            <x-ui.field name="angka" label="Angka semester (1-8)" type="number" min="1" max="8" :value="$item?->angka" required />
            <x-ui.field name="nama" label="Nama" :value="$item?->nama" placeholder="Semester 3" required maxlength="30" />
        </div>

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.semester.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
