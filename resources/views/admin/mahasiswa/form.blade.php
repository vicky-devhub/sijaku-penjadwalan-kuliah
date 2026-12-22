<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Mahasiswa</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Mahasiswa</h1></x-slot>

    <form method="POST" action="{{ $item ? route('admin.mahasiswa.update', $item) : route('admin.mahasiswa.store') }}"
          class="max-w-3xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field name="nim" label="NIM" :value="$item?->nim" required maxlength="20" inputmode="numeric" />
            <x-ui.field name="nama" label="Nama lengkap" :value="$item?->nama" required maxlength="120" />
            <x-ui.select name="jenis_kelamin" label="Jenis kelamin" :options="$opsiJenisKelamin" :selected="$item?->jenis_kelamin" placeholder="Pilih jenis kelamin" required />
            <x-ui.select name="kelas_id" label="Kelas utama" :options="$opsiKelas" :selected="$item?->kelas_id" placeholder="Belum ditentukan"
                          hint="Menampilkan kelas pada periode aktif." />
            <x-ui.select name="agama" label="Agama" :options="$opsiAgama" :selected="$item?->agama" placeholder="Belum diisi"
                          hint="Menentukan jadwal mata kuliah Agama yang tampil bagi mahasiswa." />
            <x-ui.field name="angkatan" label="Angkatan (tahun)" type="number" min="2000" :max="date('Y') + 1" :value="$item?->angkatan" />

            <div class="sm:col-span-2">
                <label for="kelas_tambahan" class="mb-1 block text-sm font-medium text-slate-700">Kelas tambahan (opsional)</label>
                <select id="kelas_tambahan" name="kelas_tambahan[]" multiple size="6"
                        class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                    @foreach ($opsiKelas as $id => $teks)
                        <option value="{{ $id }}" @selected(in_array($id, array_map('intval', (array) old('kelas_tambahan', $item?->kelasTambahan->pluck('id')->all() ?? []))))>{{ $teks }}</option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-slate-500">Untuk mahasiswa yang mengulang atau mengambil mata kuliah di kelas lain. Tahan Ctrl (Windows) atau Cmd (Mac) untuk memilih lebih dari satu.</p>
                @error('kelas_tambahan')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>

        @include('admin._akun', ['akun' => $item?->user, 'usernameDefault' => 'Kosongkan untuk memakai NIM sebagai username.'])

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.mahasiswa.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
