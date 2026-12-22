<x-app-layout>
    <x-slot name="title">Data Dosen</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Data Dosen</h1>
            <div class="flex gap-2">
                <x-ui.tombol :href="route('admin.impor-dosen.index')" varian="garis">Impor dari Excel</x-ui.tombol>
                <x-ui.tombol :href="route('admin.dosen.create')">Tambah Dosen</x-ui.tombol>
            </div>
        </div>
    </x-slot>

    @if (! empty($mirip))
        <div class="mb-4 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">{{ count($mirip) }} pasangan nama dosen sangat mirip (dugaan duplikat)</p>
            <p class="mt-1 text-xs">Periksa apakah masing-masing orang yang sama. Jika ya, ubah nama menjadi satu penulisan agar penugasan tidak terpecah.</p>
            <ul class="mt-2 space-y-1">
                @foreach ($mirip as [$a, $b])
                    <li>
                        <a href="{{ route('admin.dosen.show', $a) }}" class="underline">{{ $a->nama_lengkap }}</a>
                        &nbsp;&harr;&nbsp;
                        <a href="{{ route('admin.dosen.show', $b) }}" class="underline">{{ $b->nama_lengkap }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama atau NIDN..."
               class="w-56 rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">
        <x-ui.filter-select name="status" :options="['perlu_verifikasi' => 'Perlu verifikasi', 'terverifikasi' => 'Terverifikasi']" placeholder="Semua verifikasi" />
        <x-ui.filter-select name="kategori" :options="\App\Models\Dosen::KATEGORI + ['kosong' => 'Kategori belum diisi']" placeholder="Semua kategori" />
        <x-ui.filter-select name="akun" :options="['ada' => 'Punya akun', 'belum' => 'Belum punya akun']" placeholder="Semua akun" />
        <x-ui.tombol type="submit" varian="garis">Cari</x-ui.tombol>
        @if (request()->hasAny(['q', 'status', 'akun', 'kategori']))
            <x-ui.tombol :href="route('admin.dosen.index')" varian="garis">Reset</x-ui.tombol>
        @endif
    </form>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Tidak ada dosen yang cocok." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Nama</th><th class="px-4 py-3">NIDN</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Jabatan struktural</th><th class="px-4 py-3 text-right">SKS wajib</th><th class="px-4 py-3">Penugasan</th><th class="px-4 py-3">Akun</th><th class="px-4 py-3">Verifikasi</th><th class="px-4 py-3 text-right">Aksi</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $d)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium">{{ $d->nama_lengkap }}</td>
                            <td class="px-4 py-3">{{ $d->nidn ?? '-' }}</td>
                            <td class="px-4 py-3">@if ($d->kategori)<x-ui.badge>{{ $d->label_kategori }}</x-ui.badge>@else<span class="text-xs text-slate-400">Belum diisi</span>@endif</td>
                            <td class="px-4 py-3">{{ $d->jabatanStruktural?->nama ?? '-' }}</td>
                            <td class="px-4 py-3 text-right">{{ $d->sks_wajib }}</td>
                            <td class="px-4 py-3">{{ $d->penugasan_count }}</td>
                            <td class="px-4 py-3">
                                @if ($d->user)
                                    @if ($d->user->is_aktif)<x-ui.badge warna="hijau">{{ $d->user->username }}</x-ui.badge>@else<x-ui.badge warna="merah">Nonaktif</x-ui.badge>@endif
                                @else
                                    <x-ui.badge>Belum ada</x-ui.badge>
                                @endif
                            </td>
                            <td class="px-4 py-3"><x-ui.verifikasi :status="$d->status_verifikasi" /></td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                @if ($d->status_verifikasi !== 'terverifikasi')
                                    <form method="POST" action="{{ route('admin.dosen.verifikasi', $d) }}" class="inline">
                                        @csrf @method('PATCH')
                                        <button class="text-sm font-medium text-green-700 hover:underline">Verifikasi</button>
                                    </form>
                                @endif
                                <a href="{{ route('admin.dosen.show', $d) }}" class="text-sm font-medium text-slate-600 hover:underline">Detail</a>
                                <a href="{{ route('admin.dosen.edit', $d) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.dosen.destroy', $d)" :pesan="'Hapus dosen '.$d->nama_lengkap.'? Akun loginnya (jika ada) ikut dihapus.'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
