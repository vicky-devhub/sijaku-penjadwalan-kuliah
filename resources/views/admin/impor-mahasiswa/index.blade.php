<x-app-layout>
    <x-slot name="title">Impor Data Mahasiswa</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Impor Data Mahasiswa</h1>
            <x-ui.tombol :href="route('admin.mahasiswa.index')" varian="garis">Kembali</x-ui.tombol>
        </div>
    </x-slot>

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik aktif. Aktifkan satu tahun akademik terlebih dahulu agar kelas dapat dikenali." />
    @else
        <div class="grid gap-6 lg:grid-cols-2">
            <section class="rounded-xl bg-white p-5 shadow-sm">
                <h2 class="mb-1 text-base font-semibold text-[color:var(--tema-utama)]">Unggah Berkas</h2>
                <p class="mb-4 text-sm text-slate-500">Kelas dicocokkan dengan kelas pada periode aktif <strong>{{ $ta->kode }} {{ ucfirst($ta->periode) }}</strong>. Anda akan melihat pratinjau lebih dulu; tidak ada yang tersimpan sebelum dikonfirmasi.</p>

                <form method="POST" action="{{ route('admin.impor-mahasiswa.pratinjau') }}" enctype="multipart/form-data" class="space-y-3" x-data="{ akun: {{ old('buat_akun') ? 'true' : 'false' }} }">
                    @csrf
                    <div>
                        <label for="berkas" class="mb-1 block text-sm font-medium text-slate-700">Berkas (.xlsx, .xls, .csv; maks 10 MB)</label>
                        <input id="berkas" type="file" name="berkas" required accept=".xlsx,.xls,.csv"
                               class="block w-full rounded-lg border border-slate-300 text-sm file:mr-3 file:border-0 file:bg-slate-100 file:px-3 file:py-2">
                        @error('berkas')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>

                    <x-ui.select name="duplikat" label="Bila NIM sudah terdaftar" required selected="lewati"
                        :options="['lewati' => 'Lewati (data lama tidak diubah)', 'perbarui' => 'Perbarui (nama, jenis kelamin, kelas, agama, angkatan dari berkas)']"
                        hint="Pada mode perbarui, sel yang dikosongkan di berkas tidak menghapus data lama." />

                    <div class="rounded-lg border border-slate-200 p-3">
                        <label class="flex items-center gap-2 text-sm font-medium text-slate-700">
                            <input type="checkbox" name="buat_akun" value="1" x-model="akun" class="rounded border-slate-300 text-[color:var(--tema-utama)]">
                            Buat akun login mahasiswa (username = NIM)
                        </label>
                        <div x-show="akun" x-cloak class="mt-3">
                            <x-ui.field name="password" label="Kata sandi awal (sama untuk semua akun baru)" type="password" hint="Minimal 8 karakter. Sampaikan kepada mahasiswa dan anjurkan menggantinya setelah masuk." />
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <x-ui.tombol type="submit">Lihat Pratinjau</x-ui.tombol>
                        <x-ui.tombol :href="route('admin.impor-mahasiswa.templat')" varian="garis">Unduh Templat Excel</x-ui.tombol>
                    </div>
                </form>
            </section>

            <section class="rounded-xl bg-white p-5 text-sm text-slate-600 shadow-sm">
                <h2 class="mb-2 text-base font-semibold text-[color:var(--tema-utama)]">Format Berkas</h2>
                <p class="mb-2">Baris pertama adalah judul kolom. Kolom <strong>NIM</strong> dan <strong>Nama</strong> wajib; lainnya opsional.</p>
                <ul class="list-disc space-y-1 pl-5">
                    <li><strong>NIM</strong>: 5 sampai 20 digit angka. Format kolom ini sebagai <em>Teks</em> di Excel agar angka nol di depan tidak hilang.</li>
                    <li><strong>Jenis Kelamin</strong>: <code>L</code> / Laki-laki atau <code>P</code> / Perempuan.</li>
                    <li><strong>Kelas</strong>: kode kelas seperti <code>3A</code> atau <code>Infor. 3A</code>, harus sudah ada di Data Kelas periode aktif.</li>
                    <li><strong>Agama</strong>: Islam, Kristen Protestan (atau Kristen), Katolik, Hindu, Lainnya (Budha dan Konghucu dicatat sebagai Lainnya).</li>
                    <li><strong>Angkatan</strong>: tahun masuk, misalnya 2024.</li>
                    <li><strong>Kelas Tambahan</strong>: beberapa kelas dipisah koma, misalnya <code>3B, 3C</code>.</li>
                </ul>
                <p class="mt-3 text-xs text-slate-500">Agama menentukan jadwal Pendidikan Agama yang tampil pada mahasiswa, jadi isi kolom ini bila datanya ada.</p>
            </section>
        </div>
    @endif
</x-app-layout>
