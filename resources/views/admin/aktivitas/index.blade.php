<x-app-layout>
    <x-slot name="title">Riwayat Aktivitas</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Riwayat Aktivitas</h1></x-slot>

    @php
        $warnaAksi = ['tambah' => 'hijau', 'ubah' => 'biru', 'hapus' => 'merah', 'login_gagal' => 'merah', 'publikasi' => 'kuning', 'impor' => 'kuning', 'ekspor' => 'abu', 'login' => 'abu', 'logout' => 'abu'];
    @endphp

    <form method="GET" class="mb-4 flex flex-wrap items-end gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari deskripsi..."
               class="w-52 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="aksi" :options="$opsiAksi" placeholder="Semua aksi" />
        <x-ui.filter-select name="user_id" :options="$opsiUser" placeholder="Semua pengguna" />
        <label class="text-xs text-slate-500">Dari<input type="date" name="dari" value="{{ request('dari') }}" class="ml-1 rounded-lg border-slate-300 text-sm"></label>
        <label class="text-xs text-slate-500">Sampai<input type="date" name="sampai" value="{{ request('sampai') }}" class="ml-1 rounded-lg border-slate-300 text-sm"></label>
        <x-ui.tombol type="submit" varian="garis">Terapkan</x-ui.tombol>
        @if (request()->hasAny(['q', 'aksi', 'user_id', 'dari', 'sampai']))
            <x-ui.tombol :href="route('admin.aktivitas.index')" varian="garis">Reset</x-ui.tombol>
        @endif
    </form>
    @error('sampai')<p class="mb-3 text-xs text-red-600">{{ $message }}</p>@enderror

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Tidak ada aktivitas yang cocok dengan filter." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Pengguna</th><th class="px-4 py-3">Aksi</th><th class="px-4 py-3">Keterangan</th><th class="px-4 py-3">IP</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 align-top">
                    @foreach ($daftar as $a)
                        <tr class="hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-slate-500">{{ $a->created_at?->translatedFormat('d M Y, H:i:s') }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $a->user?->name ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3"><x-ui.badge :warna="$warnaAksi[$a->aksi] ?? 'abu'">{{ $a->aksi }}</x-ui.badge></td>
                            <td class="px-4 py-3">
                                <div>{{ $a->deskripsi }}</div>
                                @if ($a->data_lama || $a->data_baru)
                                    <details class="mt-1">
                                        <summary class="cursor-pointer text-xs text-slate-500">Lihat perubahan</summary>
                                        <div class="mt-1 grid gap-2 text-xs sm:grid-cols-2">
                                            <div><div class="font-medium text-slate-600">Sebelum</div><pre class="whitespace-pre-wrap rounded bg-slate-50 p-2">{{ json_encode($a->data_lama, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>
                                            <div><div class="font-medium text-slate-600">Sesudah</div><pre class="whitespace-pre-wrap rounded bg-slate-50 p-2">{{ json_encode($a->data_baru, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre></div>
                                        </div>
                                    </details>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs text-slate-500">{{ $a->ip_address ?? '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
