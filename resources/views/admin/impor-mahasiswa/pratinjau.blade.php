<x-app-layout>
    <x-slot name="title">Pratinjau Impor Mahasiswa</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Pratinjau Impor Mahasiswa</h1>
            <x-ui.tombol :href="route('admin.impor-mahasiswa.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </x-slot>

    @php
        $bisaSimpan = ($ringkasan['baru'] + $ringkasan['perbarui']) > 0;
        $warna = ['baru' => 'hijau', 'perbarui' => 'biru', 'lewati' => 'abu', 'galat' => 'merah'];
        $teksStatus = ['baru' => 'Baru', 'perbarui' => 'Diperbarui', 'lewati' => 'Dilewati', 'galat' => 'Ditolak'];
    @endphp

    <p class="mb-4 text-sm text-slate-600">Berkas <strong>{{ $nama }}</strong> untuk periode {{ $ta->kode }} {{ ucfirst($ta->periode) }}. Belum ada data yang tersimpan.</p>

    <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-6">
        @foreach ([['Baru', $ringkasan['baru'], 'text-green-700'], ['Diperbarui', $ringkasan['perbarui'], 'text-blue-700'], ['Dilewati', $ringkasan['lewati'], 'text-slate-600'], ['Ditolak', $ringkasan['galat'], 'text-red-700'], ['Akun dibuat', $ringkasan['akun'], 'text-[color:var(--tema-utama)]'], ['Baris tak terbaca', count($ditolak), 'text-red-700']] as [$judul, $nilai, $kelasTeks])
            <div class="rounded-xl bg-white p-4 shadow-sm">
                <div class="text-xs text-slate-500">{{ $judul }}</div>
                <div class="text-2xl font-semibold {{ $kelasTeks }}">{{ $nilai }}</div>
            </div>
        @endforeach
    </div>

    @if ($bisaSimpan)
        <form method="POST" action="{{ route('admin.impor-mahasiswa.simpan') }}" class="mb-5"
              data-konfirmasi="Simpan {{ $ringkasan['baru'] + $ringkasan['perbarui'] }} data mahasiswa ke sistem? Baris yang ditolak tidak ikut disimpan.">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="ekstensi" value="{{ $ekstensi }}">
            <x-ui.tombol type="submit" varian="emas">Simpan {{ $ringkasan['baru'] + $ringkasan['perbarui'] }} data yang valid</x-ui.tombol>
        </form>
    @else
        <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">Tidak ada baris yang dapat disimpan. Perbaiki berkas lalu unggah ulang.</div>
    @endif

    @if (count($baris))
        <h2 class="mb-2 text-sm font-semibold text-slate-700">Hasil per baris</h2>
        <div class="mb-6 overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Baris</th><th class="px-4 py-3">NIM</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">JK</th><th class="px-4 py-3">Kelas</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Keterangan</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 align-top">
                    @foreach ($baris as $b)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $b['no'] }}</td>
                            <td class="whitespace-nowrap px-4 py-3 font-mono text-xs">{{ $b['nim'] }}</td>
                            <td class="px-4 py-3">{{ $b['nama'] }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $b['jenis_kelamin'] ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3">{{ $b['kelas'] ?? '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3"><x-ui.badge :warna="$warna[$b['status']]">{{ $teksStatus[$b['status']] }}</x-ui.badge></td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                @foreach ($b['pesan'] as $p)<div class="{{ $b['status'] === 'galat' ? 'text-red-700' : '' }}">{{ $p }}</div>@endforeach
                                @if ($b['akun'])<div class="text-blue-700">Akun login akan dibuat.</div>@endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if (count($ditolak))
        <h2 class="mb-2 text-sm font-semibold text-slate-700">Baris yang tidak dapat dibaca ({{ count($ditolak) }})</h2>
        <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Baris</th><th class="px-4 py-3">Isi</th><th class="px-4 py-3">Alasan</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 align-top">
                    @foreach ($ditolak as $d)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $d['no'] }}</td>
                            <td class="px-4 py-3 font-mono text-xs">{{ \Illuminate\Support\Str::limit($d['teks'], 140) }}</td>
                            <td class="px-4 py-3 text-xs text-red-700">{{ $d['alasan'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</x-app-layout>
