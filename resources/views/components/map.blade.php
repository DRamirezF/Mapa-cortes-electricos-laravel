@props(['mode' => 'public', 'endpoint' => null])

@php
    $mode = match ($mode) {
        'public', 'picker' => $mode,
        default => throw new \InvalidArgumentException("Modo de mapa inválido: {$mode}"),
    };

    $endpoint ??= $mode === 'public' && Route::has('api.v1.outages.index')
        ? route('api.v1.outages.index')
        : null;

    $mapConfig = [
        'tileUrl' => config('map.tile_url'),
        'attribution' => config('map.attribution'),
        'tileKey' => config('map.tile_key'),
        'interval' => config('map.poll_interval'),
        'center' => [config('map.default_lat'), config('map.default_lng')],
        'zoom' => config('map.default_zoom'),
    ];

    if ($mode === 'public') {
        $mapConfig['endpoint'] = $endpoint;
    }
@endphp

<div
    {{ $attributes->merge(['class' => 'relative w-full min-h-64 overflow-hidden rounded-[var(--radius)] border border-border bg-surface']) }}
    wire:ignore
    data-map="{{ $mode }}"
    data-map-config="{{ json_encode($mapConfig) }}"
    aria-label="Mapa de cortes eléctricos"
>
    <span class="sr-only">Mapa interactivo de cortes eléctricos. Usa el teclado o el mouse sobre el mapa.</span>
</div>
