@if ($paginator->hasPages())
    <nav class="flex flex-wrap items-center justify-between gap-3 text-sm" aria-label="Halaman">
        <p class="text-slate-500">Menampilkan {{ $paginator->firstItem() }}-{{ $paginator->lastItem() }} dari {{ $paginator->total() }} data</p>
        <ul class="flex flex-wrap gap-1">
            @if ($paginator->onFirstPage())
                <li><span class="block rounded-md border border-slate-200 px-3 py-1.5 text-slate-300">Sebelumnya</span></li>
            @else
                <li><a href="{{ $paginator->previousPageUrl() }}" class="block rounded-md border border-slate-300 bg-white px-3 py-1.5 hover:bg-slate-50">Sebelumnya</a></li>
            @endif

            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="block px-2 py-1.5 text-slate-400">{{ $element }}</span></li>
                @endif
                @if (is_array($element))
                    @foreach ($element as $halaman => $url)
                        @if ($halaman == $paginator->currentPage())
                            <li><span class="block rounded-md bg-[color:var(--tema-utama)] px-3 py-1.5 font-medium text-white">{{ $halaman }}</span></li>
                        @else
                            <li><a href="{{ $url }}" class="block rounded-md border border-slate-300 bg-white px-3 py-1.5 hover:bg-slate-50">{{ $halaman }}</a></li>
                        @endif
                    @endforeach
                @endif
            @endforeach

            @if ($paginator->hasMorePages())
                <li><a href="{{ $paginator->nextPageUrl() }}" class="block rounded-md border border-slate-300 bg-white px-3 py-1.5 hover:bg-slate-50">Berikutnya</a></li>
            @else
                <li><span class="block rounded-md border border-slate-200 px-3 py-1.5 text-slate-300">Berikutnya</span></li>
            @endif
        </ul>
    </nav>
@endif
