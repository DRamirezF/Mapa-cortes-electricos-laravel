@props(['mode' => 'public'])

<div
    {{ $attributes->merge(['class' => 'relative w-full min-h-64 overflow-hidden rounded-[var(--radius)] border border-border bg-surface']) }}
    wire:ignore
    data-map="{{ $mode }}"
>
</div>
