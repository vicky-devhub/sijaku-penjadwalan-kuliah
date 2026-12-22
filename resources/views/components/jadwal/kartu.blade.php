@props(['ringkasan', 'labelHari' => 'Hari mengajar'])
<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ([['Sesi per pekan', $ringkasan['sesi']], ['Total SKS', $ringkasan['sks']], [$labelHari, $ringkasan['hari']], ['Mata kuliah', $ringkasan['mk']]] as [$label, $nilai])
        <div class="rounded-xl border-l-4 border-[color:var(--tema-utama)] bg-white p-5 shadow-sm">
            <p class="text-xs uppercase tracking-wide text-slate-500">{{ $label }}</p>
            <p class="mt-1 text-3xl font-bold text-[color:var(--tema-utama)]">{{ $nilai }}</p>
        </div>
    @endforeach
</div>
