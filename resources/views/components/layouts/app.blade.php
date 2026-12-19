@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen font-sans antialiased">
    <header class="border-b border-border bg-bg">
        <nav class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
            <a href="{{ url('/') }}" class="font-mono text-sm font-semibold tracking-tight text-text">MAPA·CORTES</a>
            <div class="flex items-center gap-4 font-mono text-[11px] uppercase tracking-widest text-text-muted">
                <a href="{{ url('/') }}" class="transition hover:text-accent">Inicio</a>
                <a href="{{ url('/mapa') }}" class="transition hover:text-accent">Mapa</a>
                @auth
                    <a href="{{ url('/reports') }}" class="transition hover:text-accent">Mis reportes</a>
                    <form method="POST" action="{{ url('/logout') }}">
                        @csrf
                        <button type="submit" class="uppercase tracking-widest transition hover:text-accent">Salir</button>
                    </form>
                @else
                    <a href="{{ url('/login') }}" class="transition hover:text-accent">Entrar</a>
                    <a href="{{ url('/register') }}" class="transition hover:text-accent">Registro</a>
                @endauth
            </div>
        </nav>
    </header>

    <main class="mx-auto w-full max-w-6xl px-4 py-10">
        {{ $slot }}
    </main>

    <footer class="border-t border-border py-6 text-center font-mono text-[11px] uppercase tracking-widest text-text-muted">
        Mapa de cortes eléctricos · OpenStreetMap
    </footer>
</body>
</html>
