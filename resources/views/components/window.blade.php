@props(['title' => null])

<div {{ $attributes->merge(['class' => 'overflow-hidden rounded-[var(--radius)] border border-border bg-bg']) }}>
    <div class="flex items-center gap-1.5 border-b border-border bg-surface px-4 py-2.5">
        <span class="size-2 rounded-full bg-accent"></span>
        <span class="size-2 rounded-full bg-border"></span>
        <span class="size-2 rounded-full bg-border"></span>
        @if ($title)
            <span class="ml-2 font-mono text-[11px] uppercase tracking-widest text-text-muted">{{ $title }}</span>
        @endif
    </div>
    {{ $slot }}
</div>
