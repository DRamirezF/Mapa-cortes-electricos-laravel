@props(['number', 'title'])

<div class="flex flex-col gap-1.5">
    <span class="font-mono text-xs tracking-widest text-accent">{{ $number }}</span>
    <h3 class="text-base font-semibold text-text">{{ $title }}</h3>
    <p class="text-sm leading-relaxed text-text-muted">{{ $slot }}</p>
</div>
