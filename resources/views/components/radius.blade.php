@props(['meters'])

@php
    $kilometers = number_format(((int) $meters) / 1000, 1, ',', '.');

    // One decimal is enough: drop the trailing ",0" so 5000 m reads "5 km" (D28).
    $label = str_ends_with($kilometers, ',0') ? substr($kilometers, 0, -2) : $kilometers;
@endphp

<span {{ $attributes->merge(['class' => 'font-mono text-[11px] uppercase tracking-widest text-text-muted']) }}>{{ $label }} km</span>
