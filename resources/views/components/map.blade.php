@props(['mode' => 'public', 'endpoint' => null, 'lat' => null, 'lng' => null, 'radiusKm' => null, 'flush' => false])

@php
    $mode = match ($mode) {
        'public', 'picker', 'preview' => $mode,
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

    // Estado inicial del modo preview (D149): viaja en la config, no por evento,
    // así existe antes de que Leaflet termine de cargar.
    if ($mode === 'preview') {
        if (! is_numeric($lat) || ! is_numeric($lng) || ! is_numeric($radiusKm)) {
            throw new \InvalidArgumentException('El modo preview requiere lat, lng y radiusKm numéricos.');
        }

        $mapConfig['initial'] = [
            'lat' => (float) $lat,
            'lng' => (float) $lng,
            'radiusKm' => (float) $radiusKm,
        ];
    }

    // El texto para lectores de pantalla describe lo que el modo permite: en
    // preview el mapa es de solo lectura (D177), no hay nada que elegir.
    $srText = $mode === 'preview'
        ? 'Mapa de solo lectura: muestra la ubicación del corte y el área del radio.'
        : 'Mapa interactivo de cortes eléctricos. Usa el teclado o el mouse sobre el mapa.';
@endphp

<div
    {{ $attributes->merge(['class' => 'relative w-full min-h-64 overflow-hidden bg-surface'.($flush ? '' : ' rounded-[var(--radius)] border border-border')]) }}
    wire:ignore
    data-map="{{ $mode }}"
    data-map-config="{{ json_encode($mapConfig) }}"
    aria-label="Mapa de cortes eléctricos"
>
    <span class="sr-only">{{ $srText }}</span>
</div>
