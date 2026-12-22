@props(['name', 'label', 'options' => [], 'selected' => null, 'required' => false, 'placeholder' => null, 'hint' => null])
<div {{ $attributes->only('class') }}>
    <label for="{{ $name }}" class="mb-1 block text-sm font-medium text-slate-700">
        {{ $label }} @if ($required)<span class="text-red-500">*</span>@endif
    </label>
    <select id="{{ $name }}" name="{{ $name }}" @required($required)
            {{ $attributes->except('class')->merge(['class' => 'w-full rounded-lg border-slate-300 text-sm focus:border-[color:var(--tema-utama)] focus:ring-[color:var(--tema-utama)]']) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $nilai => $teks)
            <option value="{{ $nilai }}" @selected((string) old($name, $selected) === (string) $nilai)>{{ $teks }}</option>
        @endforeach
    </select>
    @if ($hint)<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif
    @error($name)<p class="mt-1 text-xs text-red-600">{{ $message }}</p>@enderror
</div>
