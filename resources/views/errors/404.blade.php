<x-layouts.app title="Página no encontrada" :nav="false" :centered="true">
    <x-window class="mx-auto w-full max-w-xl" title="404 · no encontrado">
        <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
            <span class="font-mono text-xs uppercase tracking-widest text-text-muted">Error 404</span>
            <h1 class="text-3xl font-semibold tracking-tight text-text">Página no encontrada</h1>
            <p class="max-w-md text-sm text-text-muted">La dirección que buscas no existe o cambió de lugar.</p>
            <a href="{{ url('/') }}" class="mt-4 font-mono text-xs uppercase tracking-widest text-text underline-offset-4 hover:underline focus-visible:underline">Volver al inicio</a>
        </div>
    </x-window>
</x-layouts.app>
