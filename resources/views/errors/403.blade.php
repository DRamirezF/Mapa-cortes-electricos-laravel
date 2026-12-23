<x-layouts.app title="Access denied" :nav="false" :centered="true">
    <x-window class="mx-auto w-full max-w-xl" title="403 · access denied">
        <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
            <span class="font-mono text-xs uppercase tracking-widest text-text-muted">Error 403</span>
            <h1 class="text-3xl font-semibold tracking-tight text-text">Access denied</h1>
            <p class="max-w-md text-sm text-text-muted">You do not have permission to view this page.</p>
            <a href="{{ url('/') }}" class="mt-4 font-mono text-xs uppercase tracking-widest text-text underline-offset-4 hover:underline focus-visible:underline">Back to home</a>
        </div>
    </x-window>
</x-layouts.app>
