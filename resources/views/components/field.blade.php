@props(['name', 'label' => null, 'type' => 'text'])

<div class="flex flex-col gap-1.5">
    @if ($label)
        <label for="{{ $name }}" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">{{ $label }}</label>
    @endif
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $type }}" {{ $attributes->merge(['class' => 'rounded-[var(--radius)] border border-border bg-bg px-3 py-2 text-sm text-text placeholder:text-text-muted/60 focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft']) }}>
    @error($name)
        <p class="text-xs text-accent">{{ $message }}</p>
    @enderror
</div>
