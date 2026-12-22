<x-app-layout>
    <x-slot name="title">{{ $judulHalaman }}</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">{{ $judulHalaman }}</h1>
            <x-ui.tombol :href="route($awalan . '.index')" varian="garis">Kembali</x-ui.tombol>
        </div>
    </x-slot>

    <div class="space-y-4">
        <x-saran.rincian :saran="$saran" />

        <div class="max-w-3xl space-y-4">
            <form method="POST" action="{{ route($awalan . '.balas', $saran) }}" class="rounded-xl bg-white p-4 shadow-sm">
                @csrf
                <label for="isi" class="mb-1 block text-sm font-medium text-slate-700">Balas kepada {{ $saran->nama_pengirim }}</label>
                <textarea id="isi" name="isi" rows="4" required minlength="2" maxlength="2000"
                          class="w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]">{{ old('isi') }}</textarea>
                @error('isi')<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
                <div class="mt-3"><x-ui.tombol type="submit">Kirim Balasan</x-ui.tombol></div>
            </form>

            <div class="flex flex-wrap items-center gap-3 rounded-xl bg-white p-4 shadow-sm">
                <form method="POST" action="{{ route($awalan . '.status', $saran) }}" class="flex items-center gap-2">
                    @csrf @method('PATCH')
                    <x-ui.select name="status" label="Status" :options="\App\Models\Saran::STATUS" :selected="$saran->status" class="w-52" />
                    <x-ui.tombol type="submit" varian="garis" class="mt-6">Simpan status</x-ui.tombol>
                </form>
                @if ($bolehHapus)
                    <div class="ml-auto mt-6"><x-ui.hapus :action="route($awalan . '.destroy', $saran)" pesan="Hapus saran ini beserta balasannya?" /></div>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
