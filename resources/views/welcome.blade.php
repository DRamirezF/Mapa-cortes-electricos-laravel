<x-layouts.app>
    <section class="max-w-3xl">
        <p class="font-mono text-[11px] uppercase tracking-widest text-text-muted">power outage map</p>
        <h1 class="mt-3 text-3xl font-semibold tracking-tight md:text-5xl">
            <span class="block text-text">Your area without power,</span>
            <span class="block text-text-muted">visible on the map</span>
        </h1>
        <p class="mt-4 text-base text-text-muted">
            Check active outages and report yours in a minute.
        </p>
    </section>

    <section class="mt-12">
        <h2 class="font-mono text-[11px] uppercase tracking-widest text-text-muted">How it works</h2>
        <div class="mt-4 grid gap-4 md:grid-cols-3">
            <x-card>
                <x-step number="01" title="View the map">Active outages appear as circles over the area you are viewing.</x-step>
            </x-card>
            <x-card>
                <x-step number="02" title="Report yours">Mark the point, choose the radius and duration. You only need an account.</x-step>
            </x-card>
            <x-card>
                <x-step number="03" title="Track the status">The map updates automatically, and you can close your report when the power comes back.</x-step>
            </x-card>
        </div>
    </section>

    <section class="mt-12">
        <x-map-panel height="h-80 md:h-96" />
        <p class="mt-3">
            <a href="{{ route('outages.map') }}" class="font-mono text-[11px] uppercase tracking-widest text-accent underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">View the full map</a>
        </p>
    </section>
</x-layouts.app>
