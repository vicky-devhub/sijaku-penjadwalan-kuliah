@php
    $peran = auth()->user()->role->nama ?? 'mahasiswa';
    $grup  = config('menu.' . $peran, []);
@endphp

<div class="flex h-full flex-col">

    {{-- Identitas --}}
    <div class="flex items-center gap-3 border-b border-white/10 px-5 py-5">
        @if ($logoUrl = \App\Services\LogoService::url())
            <img src="{{ $logoUrl }}" alt="Logo" class="h-11 w-11 shrink-0 rounded-full border-2 border-[color:var(--tema-aksen)] bg-white object-contain p-0.5">
        @else
            <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full border-2 border-[color:var(--tema-aksen)] text-[10px] font-bold text-[color:var(--tema-aksen)]">{{ \App\Services\PengaturanService::nilai('singkatan_institusi') }}</span>
        @endif
        <div class="leading-tight">
            <p class="text-sm font-semibold">{{ \App\Services\PengaturanService::nilai('nama_singkat_aplikasi') }}</p>
            <p class="text-[11px] text-white/60">{{ \App\Services\PengaturanService::nilai('nama_prodi') }} &middot; {{ \App\Services\PengaturanService::nilai('singkatan_institusi') }}</p>
        </div>
    </div>

    {{-- Menu --}}
    <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-4">
        @foreach ($grup as $g)
            <div>
                <p class="px-3 pb-1 text-[11px] font-semibold uppercase tracking-wider text-[color:var(--tema-aksen)]">{{ $g['judul'] }}</p>
                <ul class="space-y-0.5">
                    @foreach ($g['item'] as $item)
                        @continue(! empty($item['penerima']) && ! auth()->user()->menerimaSaran())
                        @continue(! empty($item['penyetuju']) && ! auth()->user()->bolehMenyetujuiJadwal())
                        @continue(! empty($item['tertaut']) && ! auth()->user()->punyaDataDosen())
                        @if (! empty($item['anak']))
                            {{-- Grup yang dapat dibuka; terbuka otomatis bila salah satu anaknya sedang aktif --}}
                            @php
                                $bukaGrup = collect($item['anak'])->contains(fn ($a) => request()->routeIs($a['route']) && request()->route('bagian') === ($a['param']['bagian'] ?? null));
                            @endphp
                            <li x-data="{ buka: {{ $bukaGrup ? 'true' : 'false' }} }">
                                <button type="button" @click="buka = ! buka"
                                        class="flex w-full items-center justify-between rounded-md border-l-4 px-3 py-2 text-left text-sm transition
                                               {{ $bukaGrup ? 'border-[color:var(--tema-aksen)] bg-white/10 font-medium text-white' : 'border-transparent text-white/80 hover:bg-white/5 hover:text-white' }}"
                                        :aria-expanded="buka.toString()">
                                    {{ $item['label'] }}
                                    <svg class="h-4 w-4 shrink-0 transition-transform" :class="buka ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                </button>
                                <ul x-show="buka" x-cloak class="mt-0.5 space-y-0.5 pl-4">
                                    @foreach ($item['anak'] as $anak)
                                        @php $anakAktif = request()->routeIs($anak['route']) && request()->route('bagian') === ($anak['param']['bagian'] ?? null); @endphp
                                        <li>
                                            <a href="{{ route($anak['route'], $anak['param'] ?? []) }}"
                                               class="block rounded-md border-l-2 px-3 py-1.5 text-[13px] transition
                                                      {{ $anakAktif ? 'border-[color:var(--tema-aksen)] bg-white/10 font-medium text-white' : 'border-white/15 text-white/70 hover:bg-white/5 hover:text-white' }}">
                                                {{ $anak['label'] }}
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </li>
                            @continue
                        @endif
                        @php
                            $ada   = isset($item['route']) && \Illuminate\Support\Facades\Route::has($item['route']);
                            // Menu "xxx.index" tetap aktif di halaman create/edit/show modul yang sama
                            $pola  = $ada ? (str_ends_with($item['route'], '.index') ? \Illuminate\Support\Str::beforeLast($item['route'], '.index') . '.*' : $item['route']) : null;
                            $aktif = $ada && request()->routeIs($pola);
                        @endphp
                        <li>
                            @if ($ada)
                                <a href="{{ route($item['route']) }}"
                                   class="flex items-center rounded-md border-l-4 px-3 py-2 text-sm transition
                                          {{ $aktif ? 'border-[color:var(--tema-aksen)] bg-white/10 font-medium text-white' : 'border-transparent text-white/80 hover:bg-white/5 hover:text-white' }}">
                                    {{ $item['label'] }}
                                </a>
                            @else
                                <span class="flex cursor-not-allowed items-center justify-between rounded-md border-l-4 border-transparent px-3 py-2 text-sm text-white/35">
                                    {{ $item['label'] }}
                                    <span class="rounded bg-white/10 px-1.5 py-0.5 text-[10px] uppercase">Segera</span>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </nav>

    {{-- Keluar --}}
    <div class="border-t border-white/10 p-3">
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit"
                    class="w-full rounded-md bg-[color:var(--tema-aksen)] px-3 py-2 text-sm font-semibold text-[color:var(--tema-utama)] transition hover:brightness-110">
                Keluar
            </button>
        </form>
    </div>
</div>
