<x-app-layout>
    <x-slot name="title">Saran</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Saran</h1>
            <x-ui.tombol :href="route('pimpinan.saran.create')" varian="emas">Kirim Saran</x-ui.tombol>
        </div>
    </x-slot>

    <p class="mb-4 max-w-3xl text-sm text-slate-500">
        Sampaikan saran perbaikan kepada Admin Program Studi, Ketua Program Studi, Direktur Akademik, atau Direktur Sistem Informasi. Saran bersifat pribadi: hanya Anda dan penerima yang dipilih yang dapat melihatnya. Balasan akan muncul di sini dan di Notifikasi.
    </p>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Anda belum mengirim saran." />
    @else
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Tanggal</th><th class="px-4 py-3">Judul</th><th class="px-4 py-3">Kepada</th><th class="px-4 py-3">Kategori</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Balasan</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($daftar as $s)
                        <tr class="hover:bg-slate-50">
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $s->created_at->translatedFormat('d M Y') }}</td>
                            <td class="px-4 py-3 font-medium"><a href="{{ route('pimpinan.saran.show', $s) }}" class="hover:underline">{{ $s->judul }}</a></td>
                            <td class="px-4 py-3 text-slate-600">{{ $s->label_tujuan }}</td>
                            <td class="px-4 py-3 text-slate-600">{{ $s->label_kategori }}</td>
                            <td class="px-4 py-3"><x-ui.badge :warna="$s->warna_status">{{ $s->label_status }}</x-ui.badge></td>
                            <td class="px-4 py-3 text-right">{{ $s->balasan_count }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
