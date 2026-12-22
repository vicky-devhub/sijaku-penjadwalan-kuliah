<x-app-layout>
    <x-slot name="title">Pratinjau Impor Dosen</x-slot>
    <x-slot name="header">
        <div class="flex items-center justify-between gap-3">
            <h1 class="text-lg font-semibold text-[color:var(--tema-utama)]">Pratinjau Impor Dosen</h1>
            <x-ui.tombol :href="route('admin.impor-dosen.index')" varian="garis">Batal</x-ui.tombol>
        </div>
    </x-slot>

    @php
        $jumlahSimpan = $ringkasan['baru'] + $ringkasan['perbarui'];
        $warna = ['baru' => 'hijau', 'perbarui' => 'biru', 'tetap' => 'abu', 'lewati' => 'kuning', 'galat' => 'merah'];
        $teksStatus = ['baru' => 'Baru', 'perbarui' => 'Diperbarui', 'tetap' => 'Tanpa perubahan', 'lewati' => 'Dilewati', 'galat' => 'Ditolak'];
    @endphp

    <p class="mb-4 text-sm text-slate-600">Berkas <strong>{{ $nama }}</strong>. Belum ada data yang tersimpan.</p>

    <div class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-6">
        @foreach ([['Dosen baru', $ringkasan['baru'], 'text-green-700'], ['Diperbarui', $ringkasan['perbarui'], 'text-blue-700'], ['Tanpa perubahan', $ringkasan['tetap'], 'text-slate-600'], ['Dilewati', $ringkasan['lewati'], 'text-amber-700'], ['Selisih SKS wajib', $ringkasan['selisih'], 'text-[color:var(--tema-utama)]'], ['Baris tak terbaca', count($ditolak) + $ringkasan['galat'], 'text-red-700']] as [$judul, $nilai, $kelasTeks])
            <div class="rounded-xl bg-white p-4 shadow-sm">
                <div class="text-xs text-slate-500">{{ $judul }}</div>
                <div class="text-2xl font-semibold {{ $kelasTeks }}">{{ $nilai }}</div>
            </div>
        @endforeach
    </div>

    @if ($jumlahSimpan > 0)
        <form method="POST" action="{{ route('admin.impor-dosen.simpan') }}" class="mb-5"
              data-konfirmasi="Simpan perubahan untuk {{ $jumlahSimpan }} dosen? {{ $ringkasan['baru'] }} dosen baru dibuat dengan status perlu verifikasi.">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="ekstensi" value="{{ $ekstensi }}">
            <x-ui.tombol type="submit" varian="emas">Simpan {{ $jumlahSimpan }} dosen</x-ui.tombol>
        </form>
    @else
        <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">Tidak ada dosen yang perlu dibuat atau diperbarui.</div>
    @endif

    @if (count($baris))
        <div class="mb-6 overflow-x-auto rounded-xl bg-white shadow-sm">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr><th class="px-4 py-3">Baris</th><th class="px-4 py-3">Nama</th><th class="px-4 py-3">Status</th><th class="px-4 py-3">Field diisi</th><th class="px-4 py-3 text-right">SKS wajib (berkas / sistem)</th><th class="px-4 py-3">Keterangan</th></tr>
                </thead>
                <tbody class="divide-y divide-slate-100 align-top">
                    @foreach ($baris as $b)
                        <tr>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ $b['no'] }}</td>
                            <td class="px-4 py-3">{{ $b['nama'] }}</td>
                            <td class="whitespace-nowrap px-4 py-3"><x-ui.badge :warna="$warna[$b['status']]">{{ $teksStatus[$b['status']] }}</x-ui.badge></td>
                            <td class="px-4 py-3 text-xs text-slate-600">{{ $b['diisi'] ? implode(', ', $b['diisi']) : '-' }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-right text-xs">
                                @if ($b['sks_excel'] !== null)
                                    {{ $b['sks_excel'] }} / {{ $b['sks_sistem'] }}
                                    @if ($b['selisih'] !== 0)<span class="font-semibold text-amber-700">({{ $b['selisih'] > 0 ? '+' : '' }}{{ $b['selisih'] }})</span>@endif
                                @else
                                    -
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600">@foreach ($b['pesan'] as $p)<div class="{{ $b['status'] === 'galat' ? 'text-red-700' : '' }}">{{ $p }}</div>@endforeach</td>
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
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Baris</th><th class="px-4 py-3">Isi</th><th class="px-4 py-3">Alasan</th></tr></thead>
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
