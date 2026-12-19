<x-layouts.app title="Página no encontrada">
    <x-window title="404 · no encontrado">
        <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
            <span class="font-mono text-xs uppercase tracking-widest text-accent">Error 404</span>
            <h1 class="text-3xl font-bold tracking-tight text-text">Página no encontrada</h1>
            <p class="max-w-md text-sm text-text-muted">La dirección que buscás no existe o cambió de lugar.</p>
            <a href="{{ url('/') }}" class="mt-4 font-mono text-xs uppercase tracking-widest text-accent hover:underline">Volver al inicio</a>
        </div>
    </x-window>
</x-layouts.app>
