@props(['mode' => 'public', 'endpoint' => null, 'lat' => null, 'lng' => null, 'radiusKm' => null, 'flush' => false])

@php
    $mode = match ($mode) {
        'public', 'picker', 'preview' => $mode,
        default => throw new \InvalidArgumentException("Invalid map mode: {$mode}"),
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

    // Initial state of the preview mode (D149): it travels in the config, not by event,
    // so it exists before Leaflet finishes loading.
    if ($mode === 'preview') {
        if (! is_numeric($lat) || ! is_numeric($lng) || ! is_numeric($radiusKm)) {
            throw new \InvalidArgumentException('The preview mode requires numeric lat, lng and radiusKm.');
        }

        $mapConfig['initial'] = [
            'lat' => (float) $lat,
            'lng' => (float) $lng,
            'radiusKm' => (float) $radiusKm,
        ];
    }

    // The screen reader text describes what the mode allows: in
    // preview the map is read-only (D177), there is nothing to choose.
    $srText = $mode === 'preview'
        ? 'Read-only map: shows the outage location and the radius area.'
        : 'Interactive power outage map. Use the keyboard or the mouse over the map.';
@endphp

<div
    {{ $attributes->merge(['class' => 'relative w-full min-h-64 overflow-hidden bg-surface'.($flush ? '' : ' rounded-[var(--radius)] border border-border')]) }}
    wire:ignore
    data-map="{{ $mode }}"
    data-map-config="{{ json_encode($mapConfig) }}"
    aria-label="Power outage map"
>
    <span class="sr-only">{{ $srText }}</span>
</div>
