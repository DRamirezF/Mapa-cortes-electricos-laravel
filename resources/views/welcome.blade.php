<x-layouts.app>
    <section class="max-w-3xl">
        <p class="font-mono text-[11px] uppercase tracking-widest text-text-muted">mapa de cortes eléctricos</p>
        <h1 class="mt-3 text-3xl font-semibold tracking-tight md:text-5xl">
            <span class="block text-text">Tu zona sin luz,</span>
            <span class="block text-text-muted">visible en el mapa</span>
        </h1>
        <p class="mt-4 text-base text-text-muted">
            Mira los cortes activos y reporta el tuyo en un minuto.
        </p>
    </section>

    <section class="mt-12">
        <h2 class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Cómo funciona</h2>
        <div class="mt-4 grid gap-4 md:grid-cols-3">
            <x-card>
                <x-step number="01" title="Mira el mapa">Los cortes activos aparecen como círculos sobre el área que estás viendo.</x-step>
            </x-card>
            <x-card>
                <x-step number="02" title="Reporta el tuyo">Marca el punto, elige el radio y la duración. Solo hace falta una cuenta.</x-step>
            </x-card>
            <x-card>
                <x-step number="03" title="Sigue el estado">El mapa se actualiza solo y puedes cerrar tu reporte cuando vuelva la luz.</x-step>
            </x-card>
        </div>
    </section>

    <section class="mt-12">
        <x-map-panel height="h-80 md:h-96" />
        <p class="mt-3">
            <a href="{{ route('outages.map') }}" class="font-mono text-[11px] uppercase tracking-widest text-accent underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">Ver el mapa completo</a>
        </p>
    </section>
</x-layouts.app>
