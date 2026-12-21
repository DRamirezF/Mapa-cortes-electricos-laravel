<x-layouts.app title="Demasiadas solicitudes" :nav="false" :centered="true">
    <x-window class="mx-auto w-full max-w-xl" title="429 · demasiadas solicitudes">
        <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
            <span class="font-mono text-xs uppercase tracking-widest text-text-muted">Error 429</span>
            <h1 class="text-3xl font-semibold tracking-tight text-text">Demasiadas solicitudes</h1>
            @php
                $retryAfter = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                    ? ($exception->getHeaders()['Retry-After'] ?? null)
                    : null;
                // La cuenta atrás vuelve a la página anterior solo si es interna:
                // se compara el host, no el prefijo del texto (un host como
                // "localhost:8080.evil.example.com" también empieza igual).
                $previous = url()->previous();
                $target = $previous !== '' && parse_url($previous, PHP_URL_HOST) === request()->getHost()
                    ? $previous
                    : url('/');
            @endphp
            @if ($retryAfter)
                <div class="flex flex-col items-center gap-1" data-countdown="{{ $retryAfter }}" data-countdown-target="{{ $target }}">
                    <p class="max-w-md text-sm text-text-muted">Vuelve a intentarlo en</p>
                    <p class="text-sm text-text-muted"><span class="text-2xl font-semibold text-text" data-countdown-seconds>{{ $retryAfter }}</span>s</p>
                </div>
            @else
                <p class="max-w-md text-sm text-text-muted">Espera unos segundos y vuelve a intentar.</p>
            @endif
            <a href="{{ url('/') }}" class="mt-4 font-mono text-xs uppercase tracking-widest text-text underline-offset-4 hover:underline focus-visible:underline">Volver al inicio</a>
        </div>
    </x-window>
</x-layouts.app>
