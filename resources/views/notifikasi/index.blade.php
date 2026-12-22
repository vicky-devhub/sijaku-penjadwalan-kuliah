<x-app-layout>
    <x-slot name="title">Notifikasi</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Notifikasi</h1>
            @if ($belumDibaca > 0)
                <form method="POST" action="{{ route('notifikasi.baca-semua') }}">
                    @csrf
                    <x-ui.tombol type="submit" varian="garis">Tandai semua dibaca ({{ $belumDibaca }})</x-ui.tombol>
                </form>
            @endif
        </div>
    </x-slot>

    <div class="mb-4 flex gap-2 text-sm">
        <a href="{{ route('notifikasi.index') }}" class="rounded-lg px-3 py-1.5 {{ request('tampil') !== 'belum' ? 'bg-[color:var(--tema-utama)] text-white' : 'bg-white text-slate-600 hover:bg-slate-50' }}">Semua</a>
        <a href="{{ route('notifikasi.index', ['tampil' => 'belum']) }}" class="rounded-lg px-3 py-1.5 {{ request('tampil') === 'belum' ? 'bg-[color:var(--tema-utama)] text-white' : 'bg-white text-slate-600 hover:bg-slate-50' }}">Belum dibaca</a>
    </div>

    @if ($daftar->isEmpty())
        <x-ui.kosong pesan="Tidak ada notifikasi." />
    @else
        <div class="max-w-3xl divide-y divide-slate-100 overflow-hidden rounded-xl bg-white shadow-sm">
            @foreach ($daftar as $n)
                <form method="POST" action="{{ route('notifikasi.buka', $n->id) }}">
                    @csrf
                    <button type="submit" class="flex w-full items-start gap-3 px-4 py-4 text-left hover:bg-slate-50 {{ $n->read_at ? '' : 'bg-amber-50/60' }}">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full {{ $n->read_at ? 'bg-slate-300' : 'bg-[color:var(--tema-aksen)]' }}"></span>
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm {{ $n->read_at ? 'text-slate-700' : 'font-semibold text-[color:var(--tema-utama)]' }}">{{ $n->data['judul'] ?? 'Notifikasi' }}</span>
                            <span class="mt-0.5 block text-sm text-slate-600">{{ $n->data['pesan'] ?? '' }}</span>
                            <span class="mt-1 block text-xs text-slate-400">{{ $n->created_at->translatedFormat('d F Y, H:i') }}</span>
                        </span>
                    </button>
                </form>
            @endforeach
        </div>
        <div class="mt-4">{{ $daftar->links('vendor.pagination.uncp') }}</div>
    @endif
</x-app-layout>
