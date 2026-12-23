@props(['name', 'label' => null, 'rows' => 4])

@php
    $hasError = $errors->has($name);
@endphp

<div class="flex flex-col gap-1.5">
    @if ($label)
        <label for="{{ $name }}" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">{{ $label }}</label>
    @endif
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}"
        @if ($hasError) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
        {{ $attributes->merge(['class' => 'rounded-[var(--radius)] border border-border bg-bg px-3 py-2 text-sm text-text placeholder:text-text-muted focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft']) }}>{{ $slot }}</textarea>
    @error($name)
        <p id="{{ $name }}-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
    @enderror
</div>
