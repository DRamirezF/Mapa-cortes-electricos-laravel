@props(['value'])

@php
    // Carbon::make acepta Carbon, DateTimeInterface o string: el componente no
    // rompe si llega un valor crudo de la base de datos.
    // closed_at es nullable: con null no hay fecha que mostrar ni formatear.
    $utc = $value === null ? null : \Illuminate\Support\Carbon::make($value)->utc();
@endphp

@if ($utc === null)
    <span {{ $attributes->merge(['class' => 'font-mono text-xs text-text-muted']) }}>—</span>
@else
    <time datetime="{{ $utc->format('Y-m-d\TH:i:s\Z') }}" {{ $attributes->merge(['class' => 'font-mono text-xs text-text-muted']) }}>{{ $utc->format('Y-m-d H:i') }} UTC</time>
@endif
