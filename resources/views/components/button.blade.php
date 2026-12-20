@props(['variant' => 'primary', 'type' => 'button'])

@php
    $variants = [
        'primary' => 'border border-accent bg-accent font-semibold text-white hover:bg-accent-soft hover:text-accent',
        'secondary' => 'border border-border bg-bg font-medium text-text hover:bg-accent-soft',
    ];
@endphp

<button type="{{ $type }}" {{ $attributes->merge(['class' => 'inline-flex cursor-pointer items-center justify-center gap-2 rounded-[var(--radius)] px-4 py-2 text-sm transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:cursor-not-allowed disabled:opacity-50 '.$variants[$variant]]) }}>
    {{ $slot }}
</button>
