@props(['title' => 'Outage map', 'height' => 'h-80 md:h-96'])

<div data-map-panel {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }}>
    <x-window :title="$title">
        <x-map flush class="{{ $height }}" />
    </x-window>

    <p data-map-counter role="status" aria-live="polite" aria-atomic="true"
       class="font-mono text-[11px] uppercase tracking-widest text-text-muted"></p>

    <div class="flex flex-wrap gap-2">
        <x-button variant="secondary" data-map-fit hidden>View all outages</x-button>
        <x-button variant="secondary" data-map-retry hidden>Retry</x-button>
    </div>

    <section data-map-list-section hidden aria-label="Outages in this area">
        <ul data-map-list class="grid gap-3 md:grid-cols-2"></ul>
    </section>

    <p data-map-tiles-note class="text-sm text-text-muted" hidden>
        The map's streets could not be loaded. The outages are still visible.
    </p>

    <noscript>
        <p class="text-sm text-text-muted">
            The map and outage list need JavaScript. Enable it in your browser to view them.
        </p>
    </noscript>
</div>
