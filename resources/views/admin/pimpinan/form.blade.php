<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Akun Pimpinan</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Akun Pimpinan</h1></x-slot>

    <form method="POST" action="{{ $item ? route('admin.pimpinan.update', $item) : route('admin.pimpinan.store') }}"
          class="max-w-2xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field name="name" label="Nama lengkap" :value="$item?->name" required maxlength="150" class="sm:col-span-2" />
            <x-ui.select name="jabatan" label="Jabatan" :options="$jabatan" :selected="$item?->jabatan" placeholder="Pilih jabatan" required
                         hint="Menentukan siapa yang dapat menerima saran (Ketua Program Studi dan direktur memiliki Saran Masuk)." />
            <x-ui.field name="username" label="Username" :value="$item?->username" required maxlength="50" hint="Huruf, angka, strip, dan garis bawah." />
            <x-ui.field name="email" label="Email (opsional)" type="email" :value="$item?->email" maxlength="255" />
            <x-ui.field name="password" :label="$item ? 'Kata sandi baru (kosongkan bila tidak diubah)' : 'Kata sandi awal'" type="password" :required="! $item" minlength="8" autocomplete="new-password"
                        hint="Minimal 8 karakter. Pengguna wajib menggantinya saat pertama masuk." />
        </div>
        <x-ui.select name="dosen_id" label="Tautkan ke data dosen (opsional)" :options="$opsiDosen" :selected="$item?->dosen?->id" placeholder="Tidak ditautkan"
                     hint="Untuk pimpinan yang juga mengajar: akun ini akan memiliki menu Jadwal Mengajar Saya. Jika dosen sudah punya akun dosen, akun itu akan dinonaktifkan (tidak dihapus) agar tidak ada dua akun untuk satu orang." />
        <x-ui.centang name="is_aktif" label="Akun aktif (dapat masuk ke sistem)" :checked="$item?->is_aktif ?? true" />

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.pimpinan.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
