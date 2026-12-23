@props(['title' => 'mapa público', 'height' => 'h-80 md:h-96'])

<div data-map-panel {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }}>
    <x-window :title="$title">
        <x-map flush class="{{ $height }}" />
    </x-window>

    <p data-map-counter role="status" aria-live="polite" aria-atomic="true"
       class="font-mono text-[11px] uppercase tracking-widest text-text-muted"></p>

    <div class="flex flex-wrap gap-2">
        <x-button variant="secondary" data-map-fit hidden>Ver todos los cortes</x-button>
        <x-button variant="secondary" data-map-retry hidden>Reintentar</x-button>
    </div>

    <section data-map-list-section hidden aria-label="Cortes en esta área">
        <ul data-map-list class="grid gap-3 md:grid-cols-2"></ul>
    </section>

    <p data-map-tiles-note class="text-sm text-text-muted" hidden>
        No se pudieron cargar las calles del mapa. Los cortes siguen visibles.
    </p>

    <noscript>
        <p class="text-sm text-text-muted">
            El mapa y la lista de cortes necesitan JavaScript. Actívalo en tu navegador para verlos.
        </p>
    </noscript>
</div>
