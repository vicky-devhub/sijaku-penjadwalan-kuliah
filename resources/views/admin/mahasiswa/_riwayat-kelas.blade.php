<div class="mt-6 max-w-3xl rounded-xl bg-white p-6 text-sm shadow-sm">
    <h2 class="mb-1 font-semibold text-[color:var(--tema-utama)]">Riwayat kelas per periode</h2>
    <p class="mb-3 text-slate-500">Dipakai agar mahasiswa tetap dapat melihat jadwal periode sebelumnya setelah kelasnya berganti.</p>
    @php($riwayat = $item->riwayatKelas->sortByDesc(fn ($r) => $r->tahunAkademik->kode . ($r->tahunAkademik->periode === 'genap' ? '2' : '1')))
    @if ($riwayat->isEmpty())
        <p class="text-slate-500">Belum ada riwayat kelas.</p>
    @else
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="text-left text-xs uppercase tracking-wide text-slate-500">
                <tr><th class="py-2 pr-4">Periode</th><th class="py-2 pr-4">Kelas</th><th class="py-2">Jenis</th></tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($riwayat as $r)
                    <tr>
                        <td class="py-2 pr-4">{{ $r->tahunAkademik->nama_lengkap }}</td>
                        <td class="py-2 pr-4">Sem {{ $r->kelas->semester->angka }} - {{ $r->kelas->kode }}</td>
                        <td class="py-2">{{ $r->jenis === 'utama' ? 'Utama' : 'Tambahan' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</div>
