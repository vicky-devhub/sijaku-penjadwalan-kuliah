@props(['name', 'label', 'checked' => false, 'hint' => null])
<div {{ $attributes->only('class') }}>
    <input type="hidden" name="{{ $name }}" value="0">
    <label class="inline-flex items-center gap-2 text-sm text-slate-700">
        <input type="checkbox" name="{{ $name }}" value="1" @checked((bool) old($name, $checked))
               {{ $attributes->except('class')->merge(['class' => 'rounded border-slate-300 text-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]']) }}>
        {{ $label }}
    </label>
    @if ($hint)<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif
</div>
