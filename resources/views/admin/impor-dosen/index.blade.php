<x-app-layout>
    <x-slot name="title">Impor Data Dosen</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Impor Data Dosen</h1>
            <x-ui.tombol :href="route('admin.dosen.index')" varian="garis">Kembali</x-ui.tombol>
        </div>
    </x-slot>

    <div class="grid gap-6 lg:grid-cols-2">
        <section class="rounded-xl bg-white p-5 shadow-sm">
            <h2 class="mb-1 text-base font-semibold text-[color:var(--tema-utama)]">Unggah Berkas</h2>
            <p class="mb-4 text-sm text-slate-500">Anda akan melihat pratinjau lebih dulu; tidak ada yang tersimpan sebelum dikonfirmasi.</p>

            <form method="POST" action="{{ route('admin.impor-dosen.pratinjau') }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <div>
                    <label for="berkas" class="mb-1 block text-sm font-medium text-slate-700">Berkas (.xlsx, .xls, .csv; maks 10 MB)</label>
                    <input id="berkas" type="file" name="berkas" required accept=".xlsx,.xls,.csv"
                           class="block w-full rounded-lg border border-slate-300 text-sm file:mr-3 file:border-0 file:bg-slate-100 file:px-3 file:py-2">
                    @error('berkas')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                </div>

                <label class="flex items-start gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="lewati_mirip" value="1" @checked(old('lewati_mirip')) class="mt-0.5 rounded border-slate-300 text-[color:var(--tema-utama)]">
                    <span>Lewati dosen baru yang namanya mirip dengan dosen yang sudah ada<br><span class="text-xs text-slate-500">Bila tidak dicentang, dosen tetap dibuat dan ditandai di pratinjau agar Anda dapat memeriksa kemungkinan duplikat.</span></span>
                </label>

                <div class="flex flex-wrap gap-2">
                    <x-ui.tombol type="submit">Lihat Pratinjau</x-ui.tombol>
                    <x-ui.tombol :href="route('admin.impor-dosen.templat')" varian="garis">Unduh Templat Excel</x-ui.tombol>
                </div>
            </form>
        </section>

        <section class="rounded-xl bg-white p-5 text-sm text-slate-600 shadow-sm">
            <h2 class="mb-2 text-base font-semibold text-[color:var(--tema-utama)]">Format dan Aturan</h2>
            <p class="mb-2">Dapat berupa templat (satu baris per dosen) atau lembar <strong>Rekap SKS Dosen</strong> seperti berkas acuan. Kolom <strong>Nama Dosen</strong> wajib; kolom lain opsional: Kualifikasi, Status, Jabatan Fungsional, Jabatan Struktural, SKS Wajib.</p>
            <ul class="list-disc space-y-1 pl-5">
                <li>Dosen dicocokkan lewat nama (gelar dan tanda baca diabaikan).</li>
                <li><strong>Dosen yang sudah ada:</strong> hanya field yang masih kosong yang diisi. Isian yang sudah ada tidak pernah ditimpa.</li>
                <li><strong>Dosen yang belum ada:</strong> dibuat baru dengan status <em>perlu verifikasi</em>.</li>
                <li><strong>Kategori dosen</strong> tidak diimpor; isi lewat Data Dosen.</li>
                <li><strong>SKS Wajib</strong> pada berkas tidak disimpan. Pratinjau hanya menampilkan selisihnya dengan hitungan sistem.</li>
                <li><strong>Jabatan struktural</strong> harus sudah ada di Pengaturan &gt; SKS Wajib Dosen; yang belum ada dilewati dan diberi catatan.</li>
                <li>Tanda <code>-</code> atau <code>_</code> berarti kosong.</li>
            </ul>
        </section>
    </div>
</x-app-layout>
