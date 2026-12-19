<x-layouts.app title="Sesión expirada">
    <x-window title="419 · sesión expirada">
        <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
            <span class="font-mono text-xs uppercase tracking-widest text-accent">Error 419</span>
            <h1 class="text-3xl font-bold tracking-tight text-text">La sesión expiró</h1>
            <p class="max-w-md text-sm text-text-muted">Volvé a cargar la página e intentá de nuevo.</p>
            <a href="{{ url('/') }}" class="mt-4 font-mono text-xs uppercase tracking-widest text-accent hover:underline">Volver al inicio</a>
        </div>
    </x-window>
</x-layouts.app>
