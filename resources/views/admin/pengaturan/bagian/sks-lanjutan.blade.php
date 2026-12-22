<section class="mt-6 rounded-xl bg-white p-5 shadow-sm">
    <h2 class="mb-1 text-base font-semibold text-[color:var(--tema-utama)]">SKS wajib menurut jabatan struktural</h2>
    <p class="mb-4 text-sm text-slate-500">Dosen dengan jabatan struktural memakai SKS wajib jabatan ini. Jabatan dipilih pada data dosen. Perubahan di sini langsung memengaruhi SKS wajib semua dosen yang memegang jabatan tersebut.</p>

    @if ($errors->jabatan->any())
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">
            <ul class="list-inside list-disc">@foreach ($errors->jabatan->all() as $pesan)<li>{{ $pesan }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr><th class="px-3 py-2">Jabatan struktural</th><th class="px-3 py-2">SKS wajib</th><th class="px-3 py-2">Keterangan</th><th class="px-3 py-2">Dosen</th><th class="px-3 py-2 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($jabatan as $j)
                    <tr>
                        <td class="px-3 py-2">
                            <form id="jabatan-{{ $j->id }}" method="POST" action="{{ route('admin.jabatan.update', $j) }}">@csrf @method('PUT')</form>
                            <input form="jabatan-{{ $j->id }}" name="nama" value="{{ $j->nama }}" maxlength="80" required aria-label="Nama jabatan"
                                   class="w-full min-w-48 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                        </td>
                        <td class="px-3 py-2">
                            <input form="jabatan-{{ $j->id }}" name="sks_wajib" type="number" min="0" max="24" value="{{ $j->sks_wajib }}" required aria-label="SKS wajib"
                                   class="w-20 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                        </td>
                        <td class="px-3 py-2">
                            <input form="jabatan-{{ $j->id }}" name="keterangan" value="{{ $j->keterangan }}" maxlength="255" aria-label="Keterangan"
                                   class="w-full min-w-40 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
                        </td>
                        <td class="px-3 py-2 text-slate-600">{{ $j->dosen_count }}</td>
                        <td class="space-x-3 whitespace-nowrap px-3 py-2 text-right">
                            <button form="jabatan-{{ $j->id }}" type="submit" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Simpan</button>
                            <x-ui.hapus :action="route('admin.jabatan.destroy', $j)" :pesan="'Hapus jabatan '.$j->nama.'?'" />
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-3 py-6 text-center text-slate-500">Belum ada jabatan struktural. Tambahkan di bawah.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @php $tambah = old('_aksi') === 'tambah'; @endphp
    <form method="POST" action="{{ route('admin.jabatan.store') }}" class="mt-5 grid gap-3 border-t border-slate-200 pt-4 sm:grid-cols-12">
        @csrf
        <input type="hidden" name="_aksi" value="tambah">
        <div class="sm:col-span-5">
            <label for="nama-baru" class="mb-1 block text-sm font-medium text-slate-700">Jabatan baru <span class="text-red-500">*</span></label>
            <input id="nama-baru" name="nama" value="{{ $tambah ? old('nama') : '' }}" maxlength="80" required class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        </div>
        <div class="sm:col-span-2">
            <label for="sks-baru" class="mb-1 block text-sm font-medium text-slate-700">SKS wajib <span class="text-red-500">*</span></label>
            <input id="sks-baru" name="sks_wajib" type="number" min="0" max="24" value="{{ $tambah ? old('sks_wajib') : '' }}" required class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        </div>
        <div class="sm:col-span-3">
            <label for="ket-baru" class="mb-1 block text-sm font-medium text-slate-700">Keterangan (opsional)</label>
            <input id="ket-baru" name="keterangan" value="{{ $tambah ? old('keterangan') : '' }}" maxlength="255" class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        </div>
        <div class="flex items-end sm:col-span-2"><x-ui.tombol type="submit">Tambah</x-ui.tombol></div>
    </form>
</section>
