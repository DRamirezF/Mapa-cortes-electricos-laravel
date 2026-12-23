@if ($paginator->hasPages())
    {{-- Vista propia de paginación (D155): tokens de M07, textos en español y
         números de página (los puntos no dicen cuántas páginas hay). --}}
    <nav role="navigation" aria-label="Paginación" class="mt-6 flex flex-wrap items-center justify-between gap-3">
        @if (! $paginator->onFirstPage())
            <a
                href="{{ $paginator->previousPageUrl() }}"
                rel="prev"
                class="inline-flex items-center gap-2 rounded-[var(--radius)] border border-border bg-bg px-3 py-1.5 text-sm font-medium text-text transition hover:bg-accent-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
            >Anterior</a>
        @else
            <span aria-hidden="true"></span>
        @endif

        <ul class="flex flex-wrap items-center gap-1">
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li>
                        <span class="inline-flex items-center justify-center px-2 py-1.5 text-sm text-text-muted">{{ $element }}</span>
                    </li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li>
                            @if ($page === $paginator->currentPage())
                                <span
                                    aria-current="page"
                                    class="inline-flex items-center justify-center rounded-[var(--radius)] border border-accent bg-accent px-3 py-1.5 text-sm font-semibold text-white"
                                >{{ $page }}</span>
                            @else
                                <a
                                    href="{{ $url }}"
                                    class="inline-flex items-center justify-center rounded-[var(--radius)] border border-transparent px-3 py-1.5 text-sm text-text-muted transition hover:bg-accent-soft hover:text-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
                                >{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
        </ul>

        @if ($paginator->hasMorePages())
            <a
                href="{{ $paginator->nextPageUrl() }}"
                rel="next"
                class="inline-flex items-center gap-2 rounded-[var(--radius)] border border-border bg-bg px-3 py-1.5 text-sm font-medium text-text transition hover:bg-accent-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
            >Siguiente</a>
        @else
            <span aria-hidden="true"></span>
        @endif
    </nav>
@endif
