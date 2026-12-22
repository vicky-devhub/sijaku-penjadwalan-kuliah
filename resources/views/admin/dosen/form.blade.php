<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Tambah' }} Dosen</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Tambah' }} Dosen</h1></x-slot>

    <form method="POST" action="{{ $item ? route('admin.dosen.update', $item) : route('admin.dosen.store') }}"
          class="max-w-3xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.field name="nama_lengkap" label="Nama lengkap beserta gelar" :value="$item?->nama_lengkap" required maxlength="150" class="sm:col-span-2"
                        hint="Contoh: Xuysoezo, S.Pd., M.T. Dua dosen dianggap sama bila namanya sama setelah gelar dan tanda baca diabaikan." />
            <x-ui.field name="nidn" label="NIDN" :value="$item?->nidn" maxlength="20" inputmode="numeric" hint="Boleh dikosongkan jika belum diketahui." />
            <x-ui.field name="email" label="Email" type="email" :value="$item?->email" />
            <x-ui.field name="no_hp" label="No. HP" :value="$item?->no_hp" maxlength="20" />
            <x-ui.select name="status_verifikasi" label="Status verifikasi" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" :selected="$item?->status_verifikasi ?? 'terverifikasi'" required />
            <div class="sm:col-span-2">
                <label for="catatan" class="mb-1 block text-sm font-medium text-slate-700">Catatan</label>
                <textarea id="catatan" name="catatan" rows="3" class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">{{ old('catatan', $item?->catatan) }}</textarea>
                @error('catatan')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
            </div>
        </div>

        <fieldset class="space-y-4 border-t border-slate-200 pt-5">
            <legend class="text-sm font-semibold text-slate-700">Data kepegawaian</legend>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.select name="kategori" label="Kategori dosen" :options="\App\Models\Dosen::KATEGORI" :selected="$item?->kategori" placeholder="- Belum diisi -" class="sm:col-span-2" />
                <x-ui.select name="kualifikasi" label="Kualifikasi" :options="\App\Models\Dosen::KUALIFIKASI" :selected="$item?->kualifikasi" placeholder="- Belum diisi -" />
                <x-ui.field name="kode_status" label="Kode status kepegawaian" :value="$item?->kode_status" maxlength="10"
                            hint="Mengikuti kolom STATUS pada rekap, mis. DTY, DTU, DK, DPK. Boleh dikosongkan." />
                <x-ui.select name="jabatan_fungsional" label="Jabatan fungsional" :options="\App\Models\Dosen::FUNGSIONAL" :selected="$item?->jabatan_fungsional" placeholder="- Belum diisi -" />
                <x-ui.select name="jabatan_struktural_id" label="Jabatan struktural" :options="$opsiJabatan->mapWithKeys(fn ($j) => [$j->id => $j->nama.' ('.$j->sks_wajib.' SKS)'])->all()"
                             :selected="$item?->jabatan_struktural_id" placeholder="- Tanpa jabatan struktural -"
                             hint="Daftar jabatan dan SKS wajibnya diatur di Pengaturan > SKS Wajib Dosen." />
                <x-ui.field name="sks_wajib_khusus" label="SKS wajib khusus (opsional)" type="number" :value="$item?->sks_wajib_khusus" min="0" max="24"
                            hint="Isi hanya bila berbeda dari SKS wajib jabatan. Kosong berarti mengikuti jabatan, atau nilai standar bila tanpa jabatan." />
                <x-ui.field name="alasan_sks_khusus" label="Alasan SKS wajib khusus" :value="$item?->alasan_sks_khusus" maxlength="255" />
            </div>
        </fieldset>

        @include('admin._akun', ['akun' => $item?->user, 'usernameDefault' => 'Kosongkan untuk memakai NIDN sebagai username.'])

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.dosen.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
