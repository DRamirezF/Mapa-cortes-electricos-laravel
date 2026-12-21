<x-layouts.app title="Iniciar sesión" :nav="false" :centered="true">
    <x-card class="mx-auto w-full max-w-md">
        <h1 class="text-2xl font-semibold tracking-tight text-text">Iniciar sesión</h1>
        <p class="mt-1 text-sm text-text-muted">Entra con tu cuenta para gestionar tus reportes.</p>

        <form method="POST" action="{{ route('login.store') }}" novalidate class="mt-6 flex flex-col gap-4">
            @csrf
            <x-field name="email" label="Correo electrónico" type="email" autocomplete="username" :value="is_string(old('email')) ? old('email') : ''" />
            <x-field name="password" label="Contraseña" type="password" autocomplete="current-password" />

            <x-button type="submit" class="w-full">Entrar</x-button>
        </form>

        <p class="mt-6 text-center text-sm text-text-muted">
            ¿No tienes cuenta?
            <a href="{{ route('register') }}" class="mt-1 block text-text underline underline-offset-4">Regístrate</a>
        </p>
        <a href="{{ url('/') }}" class="mt-8 block text-center font-mono text-[11px] uppercase tracking-widest text-text-muted underline underline-offset-4">Volver al inicio</a>
    </x-card>
</x-layouts.app>
