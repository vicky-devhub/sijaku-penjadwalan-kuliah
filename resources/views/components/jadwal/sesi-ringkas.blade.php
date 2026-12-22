@props(['jadwal', 'kolom' => 'kelas'])
<div class="rounded-lg border border-slate-200 p-3">
    <p class="text-sm font-semibold text-[color:var(--tema-utama)]">{{ $jadwal->mataKuliah?->nama }}</p>
    <p class="text-xs text-slate-600">
        {{ \App\Models\Jadwal::HARI[$jadwal->hari] ?? '' }}, {{ substr($jadwal->jam_mulai, 0, 5) }}-{{ substr($jadwal->jam_selesai, 0, 5) }}
        &middot; {{ $jadwal->ruangan?->nama ?? $jadwal->ruangan?->kode ?? 'ruang belum ditentukan' }}
    </p>
    <p class="text-xs text-slate-500">
        @if ($kolom === 'dosen')
            {{ $jadwal->dosen?->nama_lengkap ?? '-' }}
        @else
            Kelas {{ $jadwal->kelas->sortBy('kode')->pluck('kode')->implode(', ') }}
        @endif
    </p>
</div>
