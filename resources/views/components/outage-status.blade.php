@props(['outage'])

@php
    // The UI vocabulary (D163): the enum keeps its own labels untouched.
    [$label, $tone] = match ($outage->effectiveStatus()) {
        \App\Enums\OutageStatus::Active => ['Vigente', ''],
        \App\Enums\OutageStatus::Expired => ['Vencido', 'text-text-muted'],
        \App\Enums\OutageStatus::Closed => ['Cerrado', 'text-text-muted'],
    };
@endphp

<x-tag class="{{ $tone }}">{{ $label }}</x-tag>
