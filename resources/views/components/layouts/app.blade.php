@props(['title' => null, 'nav' => true, 'centered' => false])

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-dvh flex-col font-sans antialiased">
    @if ($nav)
        <header class="border-b border-border bg-bg">
            <nav class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                <a href="{{ url('/') }}" class="font-mono text-sm font-semibold tracking-tight text-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">MAPA·CORTES</a>
                <button type="button" id="nav-toggle" aria-controls="main-nav" aria-expanded="false" aria-label="Abrir menú" class="font-mono text-lg leading-none text-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent md:hidden">☰</button>
                @php
                    $link = 'hover:text-text hover:font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent';
                @endphp
                <div id="main-nav" class="hidden w-full flex-wrap items-center gap-6 font-mono text-[11px] uppercase tracking-widest text-text-muted md:flex md:w-auto">
                    <a href="{{ url('/') }}" @if (request()->routeIs('home')) aria-current="page" @endif class="{{ $link }}">Inicio</a>
                    <a href="{{ url('/mapa') }}" @if (request()->routeIs('outages.map')) aria-current="page" @endif class="{{ $link }}">Mapa</a>
                    @auth
                        <div class="flex flex-wrap items-center gap-6">
                            <a href="{{ url('/reports') }}" @if (request()->routeIs('reports.index')) aria-current="page" @endif class="{{ $link }}">Mis reportes</a>
                            <form method="POST" action="{{ url('/logout') }}">
                                @csrf
                                <button type="submit" class="uppercase tracking-widest {{ $link }}">Salir</button>
                            </form>
                        </div>
                    @else
                        <div class="flex flex-wrap items-center gap-3">
                            <a href="{{ url('/login') }}" @if (request()->routeIs('login')) aria-current="page" @endif class="{{ $link }}">Iniciar sesión</a>
                            <span aria-hidden="true" class="h-3 w-px bg-border"></span>
                            <a href="{{ url('/register') }}" @if (request()->routeIs('register')) aria-current="page" @endif class="inline-flex items-center justify-center rounded-[var(--radius)] border border-accent bg-accent-soft py-1 pl-3 pr-2.5 leading-none text-text hover:bg-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">Crear cuenta</a>
                        </div>
                    @endauth
                </div>
            </nav>
        </header>
    @endif

    <main class="mx-auto w-full max-w-6xl flex-1 px-4 py-10 {{ $centered ? 'flex flex-col justify-center' : '' }}">
        {{ $slot }}
    </main>

    <footer class="border-t border-border py-6 text-center font-mono text-[11px] uppercase tracking-widest text-text-muted">
        Mapa de cortes eléctricos · OpenStreetMap
    </footer>
</body>
</html>
