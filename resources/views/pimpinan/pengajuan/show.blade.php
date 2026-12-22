<x-app-layout>
    <x-slot name="title">Pengajuan Semester {{ $pengajuan->semester }}</x-slot>
    <x-slot name="header">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Pengajuan Jadwal Semester {{ $pengajuan->semester }}</h1>
            <x-ui.tombol :href="$kembali" varian="garis">Kembali</x-ui.tombol>
        </div>
    </x-slot>

    <div class="mb-5 rounded-xl bg-white p-4 shadow-sm">
        <dl class="grid gap-2 text-sm sm:grid-cols-2">
            <div><dt class="text-xs uppercase text-slate-500">Periode</dt><dd>{{ $pengajuan->tahunAkademik?->nama_lengkap }}</dd></div>
            <div><dt class="text-xs uppercase text-slate-500">Status</dt><dd><x-ui.badge :warna="['disetujui' => 'hijau', 'ditolak' => 'merah', 'menunggu' => 'kuning'][$pengajuan->status] ?? 'abu'">{{ $pengajuan->label_status }}</x-ui.badge></dd></div>
            <div><dt class="text-xs uppercase text-slate-500">Diajukan oleh</dt><dd>{{ $pengajuan->nama_pengaju ?? 'admin' }}, {{ $pengajuan->created_at->format('d/m/Y H:i') }}</dd></div>
            <div><dt class="text-xs uppercase text-slate-500">Jumlah jadwal</dt><dd>{{ $pengajuan->jumlah_jadwal }}</dd></div>
            @if ($pengajuan->catatan_pengaju)<div class="sm:col-span-2"><dt class="text-xs uppercase text-slate-500">Catatan admin</dt><dd>{{ $pengajuan->catatan_pengaju }}</dd></div>@endif
            @if ($pengajuan->status !== 'menunggu')
                <div><dt class="text-xs uppercase text-slate-500">Diputuskan oleh</dt><dd>{{ $pengajuan->nama_pemutus ?? '-' }}@if ($pengajuan->diputuskan_pada), {{ $pengajuan->diputuskan_pada->format('d/m/Y H:i') }}@endif</dd></div>
                <div><dt class="text-xs uppercase text-slate-500">Catatan keputusan</dt><dd>{{ $pengajuan->catatan_putusan ?: '-' }}</dd></div>
            @endif
        </dl>
    </div>

    @if ($baris === null)
        <p class="mb-5 text-sm text-slate-500">Rincian jadwal tidak tersimpan untuk pengajuan ini.</p>
    @else
        <div class="mb-5 overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="w-full text-sm">
                <thead><tr class="border-b text-left text-xs uppercase text-slate-500"><th class="px-4 py-2">Hari</th><th>Jam</th><th>Mata kuliah</th><th>Kelas</th><th>Dosen</th><th>Ruangan</th></tr></thead>
                <tbody>
                    @foreach ($baris as $b)
                        <tr class="border-b border-slate-100">
                            <td class="px-4 py-2">{{ $b['hari'] }}</td>
                            <td class="whitespace-nowrap">{{ $b['jam'] }}</td>
                            <td>{{ $b['mk'] }}</td>
                            <td>{{ $b['kelas'] }}</td>
                            <td>{{ $b['dosen'] }}</td>
                            <td>{{ $b['ruangan'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($pengajuan->status === 'menunggu' && $bisaPutuskan)
        <div class="grid gap-4 md:grid-cols-2">
            <form method="POST" action="{{ route('pimpinan.pengajuan.setujui', $pengajuan) }}" class="rounded-xl bg-white p-4 shadow-sm" data-konfirmasi="Setujui {{ $pengajuan->jumlah_jadwal }} jadwal semester {{ $pengajuan->semester }}?">
                @csrf
                <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Setujui</h2>
                <label class="mb-3 block text-sm"><span class="mb-1 block text-slate-600">Catatan (opsional)</span><textarea name="catatan" rows="2" maxlength="500" class="w-full rounded-lg border-slate-300 text-sm">{{ old('catatan') }}</textarea></label>
                <x-ui.tombol type="submit" varian="emas">Setujui pengajuan</x-ui.tombol>
            </form>

            <form method="POST" action="{{ route('pimpinan.pengajuan.tolak', $pengajuan) }}" class="rounded-xl bg-white p-4 shadow-sm" data-konfirmasi="Tolak pengajuan ini dan kembalikan ke admin?">
                @csrf
                <h2 class="mb-2 text-sm font-semibold text-[color:var(--tema-utama)]">Tolak</h2>
                <label class="mb-3 block text-sm"><span class="mb-1 block text-slate-600">Alasan penolakan (wajib)</span><textarea name="catatan" rows="2" maxlength="500" required class="w-full rounded-lg border-slate-300 text-sm"></textarea></label>
                @error('catatan')<p class="mb-2 text-sm text-red-600">{{ $message }}</p>@enderror
                <x-ui.tombol type="submit" varian="bahaya">Tolak pengajuan</x-ui.tombol>
            </form>
        </div>
    @endif
</x-app-layout>
