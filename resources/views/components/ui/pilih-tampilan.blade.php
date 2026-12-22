@props(['tampil' => null])
{{-- Kotak pilihan jadwal yang ditampilkan untuk pimpinan (10E-1). Kosong = Dipublikasikan. --}}
<select name="tampil" aria-label="Jadwal yang ditampilkan" {{ $attributes->merge(['class' => 'rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]']) }}>
    <option value="">{{ \App\Support\TampilanJadwalPimpinan::labelBawaan() }}</option>
    @foreach (\App\Support\TampilanJadwalPimpinan::opsiTambahan() as $nilai => $teks)
        <option value="{{ $nilai }}" @selected(\App\Support\TampilanJadwalPimpinan::kunci($tampil) === $nilai)>{{ $teks }}</option>
    @endforeach
</select>
