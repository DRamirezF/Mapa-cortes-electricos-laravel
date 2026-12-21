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
                <a href="{{ url('/') }}" class="font-mono text-sm font-semibold tracking-tight text-text">MAPA·CORTES</a>
                @php
                    $link = 'transition hover:text-text hover:font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent';
                @endphp
                <div class="flex flex-wrap items-center gap-4 font-mono text-[11px] uppercase tracking-widest text-text-muted">
                    <a href="{{ url('/') }}" @if (request()->routeIs('home')) aria-current="page" @endif class="{{ $link }}">Inicio</a>
                    <a href="{{ url('/mapa') }}" @if (request()->routeIs('outages.map')) aria-current="page" @endif class="{{ $link }}">Mapa</a>
                    @auth
                        <a href="{{ url('/reports') }}" @if (request()->routeIs('reports.index')) aria-current="page" @endif class="{{ $link }}">Mis reportes</a>
                        <form method="POST" action="{{ url('/logout') }}">
                            @csrf
                            <button type="submit" class="uppercase tracking-widest {{ $link }}">Salir</button>
                        </form>
                    @else
                        <a href="{{ url('/login') }}" @if (request()->routeIs('login')) aria-current="page" @endif class="{{ $link }}">Entrar</a>
                        <a href="{{ url('/register') }}" @if (request()->routeIs('register')) aria-current="page" @endif class="{{ $link }}">Registro</a>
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
