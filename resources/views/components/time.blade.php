@props(['value'])

@php
    $utc = $value->copy()->utc();
@endphp

<time datetime="{{ $utc->format('Y-m-d\TH:i:s\Z') }}" {{ $attributes->merge(['class' => 'font-mono text-xs text-text-muted']) }}>{{ $utc->format('Y-m-d H:i') }} UTC</time>
