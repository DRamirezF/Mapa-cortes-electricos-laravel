<x-layouts.app title="Error del servidor" :nav="false" :centered="true">
    <x-window class="mx-auto w-full max-w-xl" title="500 · error del servidor">
        <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
            <span class="font-mono text-xs uppercase tracking-widest text-text-muted">Error 500</span>
            <h1 class="text-3xl font-semibold tracking-tight text-text">Algo salió mal</h1>
            <p class="max-w-md text-sm text-text-muted">Error interno del servidor. Inténtalo de nuevo más tarde.</p>
            <a href="{{ url('/') }}" class="mt-4 font-mono text-xs uppercase tracking-widest text-text underline-offset-4 hover:underline focus-visible:underline">Volver al inicio</a>
        </div>
    </x-window>
</x-layouts.app>
