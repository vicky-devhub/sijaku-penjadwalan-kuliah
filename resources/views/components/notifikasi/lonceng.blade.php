@php
    $pengguna = auth()->user();
    $belum = $pengguna->unreadNotifications()->count();
    $terbaru = $pengguna->notifications()->latest()->limit(5)->get();
@endphp
<div x-data="{ buka: false }" class="relative">
    <button type="button" @click="buka = !buka" @click.outside="buka = false"
            class="relative rounded-full p-2 text-slate-600 hover:bg-slate-100" aria-label="Notifikasi">
        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/>
        </svg>
        @if ($belum > 0)
            <span class="absolute -right-0.5 -top-0.5 flex h-5 min-w-5 items-center justify-center rounded-full bg-[color:var(--tema-aksen)] px-1 text-[11px] font-bold text-[color:var(--tema-utama)]">{{ $belum > 99 ? '99+' : $belum }}</span>
        @endif
    </button>

    <div x-show="buka" x-cloak x-transition
         class="absolute right-0 z-40 mt-2 w-80 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg">
        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-2">
            <span class="text-sm font-semibold text-[color:var(--tema-utama)]">Notifikasi</span>
            @if ($belum > 0)
                <form method="POST" action="{{ route('notifikasi.baca-semua') }}">
                    @csrf
                    <button type="submit" class="text-xs font-medium text-slate-600 hover:underline">Tandai semua dibaca</button>
                </form>
            @endif
        </div>

        @forelse ($terbaru as $n)
            <form method="POST" action="{{ route('notifikasi.buka', $n->id) }}">
                @csrf
                <button type="submit" class="block w-full border-b border-slate-100 px-4 py-3 text-left hover:bg-slate-50 {{ $n->read_at ? '' : 'bg-amber-50/60' }}">
                    <span class="block text-sm {{ $n->read_at ? 'text-slate-700' : 'font-semibold text-[color:var(--tema-utama)]' }}">{{ $n->data['judul'] ?? 'Notifikasi' }}</span>
                    <span class="mt-0.5 block text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($n->data['pesan'] ?? '', 90) }}</span>
                    <span class="mt-1 block text-[11px] text-slate-400">{{ $n->created_at->diffForHumans() }}</span>
                </button>
            </form>
        @empty
            <p class="px-4 py-6 text-center text-sm text-slate-500">Belum ada notifikasi.</p>
        @endforelse

        <a href="{{ route('notifikasi.index') }}" class="block px-4 py-2 text-center text-xs font-medium text-[color:var(--tema-utama)] hover:bg-slate-50">Lihat semua notifikasi</a>
    </div>
</div>
