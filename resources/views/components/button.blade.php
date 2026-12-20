@props(['variant' => 'primary', 'type' => 'button'])

@php
    $variants = [
        'primary' => 'bg-accent text-text hover:bg-accent-soft hover:ring-1 hover:ring-accent',
        'secondary' => 'border border-border bg-bg text-text hover:bg-accent-soft',
    ];
@endphp

<button type="{{ $type }}" {{ $attributes->merge(['class' => 'inline-flex items-center justify-center gap-2 rounded-[var(--radius)] px-4 py-2 text-sm font-medium transition focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:cursor-not-allowed disabled:opacity-50 '.$variants[$variant]]) }}>
    {{ $slot }}
</button>
