@props(['name', 'options' => [], 'placeholder' => 'Semua', 'selected' => null])
<select name="{{ $name }}" {{ $attributes->merge(['class' => 'rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]']) }}>
    <option value="">{{ $placeholder }}</option>
    @foreach ($options as $nilai => $teks)
        <option value="{{ $nilai }}" @selected((string) ($selected ?? request($name)) === (string) $nilai)>{{ $teks }}</option>
    @endforeach
</select>
