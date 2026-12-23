@props(['value'])

@php
    // Carbon::make accepts Carbon, DateTimeInterface or string: the component does not
    // break if a raw database value arrives.
    // closed_at is nullable: with null there is no date to show or format.
    $utc = $value === null ? null : \Illuminate\Support\Carbon::make($value)->utc();
@endphp

@if ($utc === null)
    <span {{ $attributes->merge(['class' => 'font-mono text-xs text-text-muted']) }}>—</span>
@else
    <time datetime="{{ $utc->format('Y-m-d\TH:i:s\Z') }}" {{ $attributes->merge(['class' => 'font-mono text-xs text-text-muted']) }}>{{ $utc->format('Y-m-d H:i') }} UTC</time>
@endif
