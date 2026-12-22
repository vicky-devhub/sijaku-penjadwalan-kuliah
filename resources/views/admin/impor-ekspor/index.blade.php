<x-app-layout>
    <x-slot name="title">Impor dan Ekspor</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Impor dan Ekspor Jadwal</h1></x-slot>

    @if (! $ta)
        <x-ui.kosong pesan="Belum ada tahun akademik aktif. Aktifkan satu tahun akademik terlebih dahulu." />
    @else
        <p class="mb-4 text-sm text-slate-600">Periode aktif: <strong>{{ $ta->kode }} {{ ucfirst($ta->periode) }}</strong>. Ekspor dan impor selalu mengacu ke periode ini.</p>

        <div class="grid gap-6 lg:grid-cols-2">
            {{-- ---------------- EKSPOR ---------------- --}}
            <section class="rounded-xl bg-white p-5 shadow-sm">
                <h2 class="mb-1 text-base font-semibold text-[color:var(--tema-utama)]">Ekspor Jadwal</h2>
                <p class="mb-4 text-sm text-slate-500">Mengekspor jadwal resmi (bukan simulasi). Tanpa filter status, jadwal versi lama (revised/archived) tidak ikut.</p>
                <form method="GET" action="{{ route('admin.impor-ekspor.ekspor') }}" class="grid gap-3 sm:grid-cols-2">
                    <x-ui.select name="jenis" label="Jenis dokumen" required selected="mahasiswa" class="sm:col-span-2"
                        :options="['mahasiswa' => 'Jadwal untuk mahasiswa (per kelas)', 'dosen' => 'Rekap jadwal dosen', 'data' => 'Data datar (untuk impor ulang)']"
                        hint="Mahasiswa: blok per semester dan kelas dengan total SKS. Dosen: rekap menurut nama dosen." />
                    <x-ui.select name="format" label="Format" :options="['pdf' => 'PDF', 'xlsx' => 'Excel (.xlsx)', 'csv' => 'CSV (hanya data datar)']" selected="pdf" required />
                    <x-ui.select name="susunan" label="Susunan kolom rekap dosen" selected="otomatis"
                        :options="['otomatis' => 'Otomatis (genap: hari dulu, ganjil: kelas dulu)', 'hari' => 'Hari, Jam, Kelas, Mata Kuliah, Dosen, Ruangan, SKS', 'kelas' => 'Kelas, Mata Kuliah, SKS, Jam, Hari, Ruangan, Dosen']" />
                    <x-ui.select name="semester" label="Semester" :options="array_combine(range(1, 8), range(1, 8))" placeholder="Semua semester" />
                    <x-ui.select name="kelas_id" label="Kelas" :options="$kelas" placeholder="Semua kelas" />
                    <x-ui.select name="dosen_id" label="Dosen" :options="$dosen" placeholder="Semua dosen" />
                    <x-ui.select name="status" label="Status" :options="$status" placeholder="Semua (kecuali versi lama)" />

                    <details class="sm:col-span-2 rounded-lg border border-slate-200 p-3">
                        <summary class="cursor-pointer text-sm font-medium text-slate-700">Tanda tangan pada PDF (opsional)</summary>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <x-ui.field name="tanggal" label="Tanggal dokumen" type="date" :value="now()->format('Y-m-d')" />
                            <div></div>
                            <x-ui.field name="dekan_nama" label="Nama Dekan" :value="$pejabat['dekan_nama']" />
                            <x-ui.field name="dekan_nidn" label="NIDN Dekan" :value="$pejabat['dekan_nidn']" />
                            <x-ui.field name="kaprodi_nama" label="Nama Ketua Prodi" :value="$pejabat['kaprodi_nama']" />
                            <x-ui.field name="kaprodi_nidn" label="NIDN Ketua Prodi" :value="$pejabat['kaprodi_nidn']" />
                        </div>
                        <p class="mt-2 text-xs text-slate-500">Yang Anda isi di sini diingat untuk ekspor berikutnya. Bila dikosongkan, PDF memuat garis titik-titik untuk diisi manual.</p>
                    </details>
                    <div class="sm:col-span-2"><x-ui.tombol type="submit" varian="emas">Unduh</x-ui.tombol></div>
                </form>
            </section>

            {{-- ---------------- IMPOR ---------------- --}}
            <section class="rounded-xl bg-white p-5 shadow-sm">
                <h2 class="mb-1 text-base font-semibold text-[color:var(--tema-utama)]">Impor Penugasan dan Jadwal</h2>
                <p class="mb-3 text-sm text-slate-500">Unggah berkas Excel/CSV atau PDF jadwal. Anda akan melihat <strong>pratinjau</strong> lebih dulu; tidak ada yang tersimpan sebelum Anda mengonfirmasi.</p>
                <form method="POST" action="{{ route('admin.impor-ekspor.pratinjau') }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <div>
                        <label for="berkas" class="mb-1 block text-sm font-medium text-slate-700">Berkas (.xlsx, .xls, .csv, .pdf; maks 10 MB)</label>
                        <input id="berkas" type="file" name="berkas" required accept=".xlsx,.xls,.csv,.pdf"
                               class="block w-full rounded-lg border border-slate-300 text-sm file:mr-3 file:border-0 file:bg-slate-100 file:px-3 file:py-2">
                        @error('berkas')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <x-ui.tombol type="submit">Lihat Pratinjau</x-ui.tombol>
                        <x-ui.tombol :href="route('admin.impor-ekspor.templat')" varian="garis">Unduh Templat Excel</x-ui.tombol>
                    </div>
                </form>

                <div class="mt-4 space-y-2 rounded-lg bg-slate-50 p-3 text-xs text-slate-600">
                    <p><strong>Kolom Excel/CSV:</strong> Kelas, Mata Kuliah, SKS, Hari, Jam Mulai, Jam Selesai, Ruangan, Dosen. Kolom Hari, Jam, dan Ruangan boleh dikosongkan bersama untuk mengimpor penugasan saja. Beberapa kelas dipisah koma (kelas gabungan).</p>
                    <p><strong>Aturan:</strong> kelas dan ruangan harus sudah ada di data master. Mata kuliah dan dosen yang belum ada dibuat dengan status <em>perlu verifikasi</em>. Jadwal yang bentrok tidak disimpan. Hasil impor berstatus <em>Draft</em>.</p>
                    <p><strong>PDF:</strong> hanya baris yang kelasnya dapat dipastikan yang diterima. Baris dengan jam rusak atau kelas yang tidak jelas ditampilkan sebagai ditolak, tidak ditebak. Untuk PDF yang tidak terbaca baik, ekspor ke Excel lalu rapikan.</p>
                </div>
            </section>
        </div>
    @endif
</x-app-layout>
