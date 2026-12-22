<x-app-layout>
    <x-slot name="title">Tahun Akademik</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Tahun Akademik</h1>
            <x-ui.tombol :href="route('admin.tahun-akademik.create')">Tambah Tahun Akademik</x-ui.tombol>
        </div>
    </x-slot>

    <p class="mb-4 text-sm text-slate-600">Hanya satu periode yang boleh aktif. Semester 1 sampai 8 dibuat otomatis saat periode ditambahkan.</p>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Belum ada tahun akademik." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Periode</th><th class="px-4 py-3">Masa Berlaku</th>
                        <th class="px-4 py-3">Semester</th><th class="px-4 py-3">Penugasan</th><th class="px-4 py-3">Jadwal</th>
                        <th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $ta)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-3 font-medium">{{ $ta->nama_lengkap }}</td>
                            <td class="px-4 py-3 text-slate-600">
                                {{ $ta->tanggal_mulai?->format('d/m/Y') ?? '-' }} s.d. {{ $ta->tanggal_selesai?->format('d/m/Y') ?? '-' }}
                            </td>
                            <td class="px-4 py-3">{{ $ta->semester_count }}</td>
                            <td class="px-4 py-3">{{ $ta->penugasan_count }}</td>
                            <td class="px-4 py-3">{{ $ta->jadwal_count }}</td>
                            <td class="px-4 py-3">
                                @if ($ta->is_aktif)<x-ui.badge warna="hijau">Aktif</x-ui.badge>@else<x-ui.badge>Tidak aktif</x-ui.badge>@endif
                            </td>
                            <td class="space-x-3 whitespace-nowrap px-4 py-3 text-right">
                                @unless ($ta->is_aktif)
                                    <form method="POST" action="{{ route('admin.tahun-akademik.aktifkan', $ta) }}" class="inline"
                                          data-konfirmasi="Jadikan {{ $ta->nama_lengkap }} sebagai periode aktif? Periode aktif sebelumnya akan dinonaktifkan.">
                                        @csrf @method('PATCH')
                                        <button class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Aktifkan</button>
                                    </form>
                                @endunless
                                <a href="{{ route('admin.tahun-akademik.edit', $ta) }}" class="text-sm font-medium text-[color:var(--tema-utama)] hover:underline">Ubah</a>
                                <x-ui.hapus :action="route('admin.tahun-akademik.destroy', $ta)" :pesan="'Hapus tahun akademik '.$ta->nama_lengkap.'?'" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
