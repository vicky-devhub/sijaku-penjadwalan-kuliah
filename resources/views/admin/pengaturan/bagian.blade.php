<x-app-layout>
    @php $warnaLogin = \App\Services\PengaturanService::warnaLogin(); @endphp
    <x-slot name="title">{{ $judul }}</x-slot>
    <x-slot name="header"><h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Pengaturan <span class="font-normal text-slate-400">/</span> {{ $judul }}</h1></x-slot>

    <form method="POST" action="{{ route('admin.pengaturan.update', $bagian) }}" @if ($bagian === 'identitas') enctype="multipart/form-data" @endif class="space-y-6">
        @csrf
        @method('PUT')

        @if ($errors->any())
            <div class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700">Ada isian yang perlu diperbaiki. Periksa pesan merah di bawah.</div>
        @endif

        <section class="rounded-xl bg-white p-5 shadow-sm">
            <h2 class="mb-1 text-base font-semibold text-[color:var(--tema-utama)]">{{ $judul }}</h2>
            <p class="mb-4 text-sm text-slate-500">{{ $catatan }}</p>

            @include('admin.pengaturan.bagian.' . $bagian)
        </section>

        <div><x-ui.tombol type="submit" varian="emas">Simpan</x-ui.tombol></div>
    </form>

    {{-- Bagian tambahan di luar formulir utama (mis. tabel yang punya formulir sendiri); dilewati bila tidak ada --}}
    @includeIf('admin.pengaturan.bagian.' . $bagian . '-lanjutan')
</x-app-layout>
