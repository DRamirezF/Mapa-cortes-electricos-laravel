@props(['title' => null, 'nav' => true, 'centered' => false])

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' · '.config('app.name') : config('app.name') }}</title>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-dvh flex-col font-sans antialiased">
    @if ($nav)
        <header class="relative border-b border-border bg-bg">
            <nav class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-3 px-4 py-3">
                <a href="{{ url('/') }}" class="font-mono text-sm font-semibold tracking-tight text-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">MAP·OUTAGES</a>
                <button type="button" id="nav-toggle" aria-controls="main-nav" aria-expanded="false" aria-label="Open menu" class="font-mono text-lg leading-none text-text focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent md:hidden">☰</button>
                @php
                    $link = 'hover:text-text hover:font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent';
                    // The current section is highlighted (and already carries aria-current="page").
                    $active = 'font-semibold text-text';
                    $for = fn (string $pattern) => request()->routeIs($pattern) ? $active : $link;
                    // On mobile each link takes the full width and 44 px of touch height; from md it returns to the compact size.
                    $item = 'block w-full py-3 text-sm md:w-auto md:py-0 md:text-[11px]';
                @endphp
                <div id="main-nav" class="absolute inset-x-0 top-full z-20 hidden w-full flex flex-col items-start gap-0 border-b border-border bg-bg px-4 py-2 font-mono text-[11px] uppercase tracking-widest text-text-muted shadow-sm md:static md:flex md:w-auto md:flex-row md:items-center md:gap-6 md:border-0 md:px-0 md:py-0 md:shadow-none">
                    <a href="{{ url('/') }}" @if (request()->routeIs('home')) aria-current="page" @endif class="{{ $item }} {{ $for('home') }}">Home</a>
                    <a href="{{ url('/mapa') }}" @if (request()->routeIs('outages.map')) aria-current="page" @endif class="{{ $item }} {{ $for('outages.map') }}">Map</a>
                    @auth
                        <div class="flex w-full flex-col items-start gap-0 md:w-auto md:flex-row md:items-center md:gap-6">
                            <a href="{{ url('/reports') }}" @if (request()->routeIs('reports.*')) aria-current="page" @endif class="{{ $item }} {{ $for('reports.*') }}">My reports</a>
                            <form method="POST" action="{{ url('/logout') }}" class="w-full md:w-auto">
                                @csrf
                                <button type="submit" class="w-full text-left uppercase tracking-widest {{ $item }} {{ $link }}">Log out</button>
                            </form>
                        </div>
                    @else
                        <div class="flex w-full flex-col items-start gap-0 md:w-auto md:flex-row md:items-center md:gap-3">
                            <a href="{{ url('/login') }}" @if (request()->routeIs('login')) aria-current="page" @endif class="{{ $item }} {{ $for('login') }}">Log in</a>
                            <span aria-hidden="true" class="h-px w-full bg-border md:h-3 md:w-px"></span>
                            <a href="{{ url('/register') }}" @if (request()->routeIs('register')) aria-current="page" @endif class="inline-flex w-full items-center justify-center rounded-[var(--radius)] border border-accent bg-accent-soft py-3 pl-3 pr-2.5 text-sm leading-none text-text hover:bg-bg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent md:w-auto md:py-1 md:text-[11px]">Register</a>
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
        Power outage map · OpenStreetMap
    </footer>
</body>
</html>
