<x-layouts.app title="Too many requests" :nav="false" :centered="true">
    <x-window class="mx-auto w-full max-w-xl" title="429 · too many requests">
        <div class="flex flex-col items-center gap-3 px-6 py-16 text-center">
            <span class="font-mono text-xs uppercase tracking-widest text-text-muted">Error 429</span>
            <h1 class="text-3xl font-semibold tracking-tight text-text">Too many requests</h1>
            @php
                $retryAfter = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                    ? ($exception->getHeaders()['Retry-After'] ?? null)
                    : null;
                // The back-to-previous-page countdown only goes back if the host is internal:
                // the host is compared, not the text prefix (a host like
                // "localhost:8080.evil.example.com" also starts the same way).
                $previous = url()->previous();
                $target = $previous !== '' && parse_url($previous, PHP_URL_HOST) === request()->getHost()
                    ? $previous
                    : url('/');
            @endphp
            @if ($retryAfter)
                <div class="flex flex-col items-center gap-1" data-countdown="{{ $retryAfter }}" data-countdown-target="{{ $target }}">
                    <p class="max-w-md text-sm text-text-muted">Try again in</p>
                    <p class="text-sm text-text-muted"><span class="text-2xl font-semibold text-text" data-countdown-seconds>{{ $retryAfter }}</span>s</p>
                </div>
            @else
                <p class="max-w-md text-sm text-text-muted">Wait a few seconds and try again.</p>
            @endif
            <a href="{{ url('/') }}" class="mt-4 font-mono text-xs uppercase tracking-widest text-text underline-offset-4 hover:underline focus-visible:underline">Back to home</a>
        </div>
    </x-window>
</x-layouts.app>
