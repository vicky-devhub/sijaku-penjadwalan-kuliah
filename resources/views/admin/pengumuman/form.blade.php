<x-app-layout>
    <x-slot name="title">{{ $item ? 'Ubah' : 'Buat' }} Pengumuman</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $item ? 'Ubah' : 'Buat' }} Pengumuman</h1></x-slot>

    <form method="POST" action="{{ $item ? route('admin.pengumuman.update', $item) : route('admin.pengumuman.store') }}"
          x-data="{ target: @js(old('target', $item?->target ?? 'semua')) }"
          class="max-w-3xl space-y-5 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($item) @method('PUT') @endif

        <x-ui.field name="judul" label="Judul" :value="$item?->judul" required maxlength="200" />

        <div>
            <label for="isi" class="mb-1 block text-sm font-medium text-slate-700">Isi pengumuman <span class="text-red-500">*</span></label>
            <textarea id="isi" name="isi" rows="7" required maxlength="5000"
                      class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">{{ old('isi', $item?->isi) }}</textarea>
            @error('isi')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.select name="jenis" label="Jenis" :options="$opsiJenis" :selected="$item?->jenis ?? 'informasi'" required />
            <x-ui.select name="target" label="Sasaran" :options="$opsiTarget" :selected="$item?->target ?? 'semua'" required x-model="target" />
            <div x-show="target === 'kelas'" x-cloak class="sm:col-span-2">
                <x-ui.select name="kelas_id" label="Kelas" :options="$opsiKelas" :selected="$item?->kelas_id" placeholder="Pilih kelas"
                             hint="Hanya mahasiswa pada kelas ini (kelas utama atau tambahan) yang menerima dan melihat pengumuman." />
            </div>
        </div>

        @if ($item?->dipublikasikan_pada)
            <p class="rounded-lg bg-green-50 px-3 py-2 text-sm text-green-800">Pengumuman ini sudah terbit pada {{ $item->dipublikasikan_pada->translatedFormat('d F Y, H:i') }}. Perubahan langsung tampil; notifikasi tidak dikirim ulang.</p>
        @else
            <x-ui.centang name="terbitkan" label="Terbitkan sekarang dan kirim notifikasi" :checked="false"
                          hint="Bila tidak dicentang, pengumuman disimpan sebagai draf dan belum tampil kepada pengguna." />
        @endif

        <div class="flex gap-2">
            <x-ui.tombol type="submit">Simpan</x-ui.tombol>
            <x-ui.tombol :href="route('admin.pengumuman.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </form>
</x-app-layout>
