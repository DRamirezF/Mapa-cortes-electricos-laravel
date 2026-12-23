<x-layouts.app title="Log in" :centered="true">
    <x-card class="mx-auto w-full max-w-md">
        <h1 class="text-2xl font-semibold tracking-tight text-text">Log in</h1>
        <p class="mt-1 text-sm text-text-muted">Log in with your account to manage your reports.</p>

        <form method="POST" action="{{ route('login.store') }}" novalidate data-required-form class="mt-6 flex flex-col gap-4">
            @csrf
            <div class="flex flex-col gap-1.5">
                <x-field name="email" label="Email" type="email" autocomplete="username" required :value="is_string(old('email')) ? old('email') : ''" />
                <p id="email-client-error" data-client-error="email" hidden class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text"></p>
            </div>
            <div class="flex flex-col gap-2">
                <div class="flex flex-col gap-1.5">
                    <x-field name="password" label="Password" type="password" autocomplete="current-password" required />
                    <p id="password-client-error" data-client-error="password" hidden class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text"></p>
                </div>
                <div class="flex justify-end">
                    <button type="button" data-password-toggle="password" aria-pressed="false" class="font-mono text-[11px] uppercase tracking-widest text-text-muted underline-offset-4 hover:underline focus-visible:underline">Show</button>
                </div>
            </div>

            <x-button type="submit" class="w-full">Log in</x-button>
        </form>

        <p class="mt-6 text-center text-sm text-text-muted">
            Don't have an account?
            <a href="{{ route('register') }}" class="mx-auto mt-1 block w-fit text-text underline-offset-4 hover:underline focus-visible:underline">Register</a>
        </p>
        <a href="{{ url('/') }}" class="mx-auto mt-8 block w-fit font-mono text-[11px] uppercase tracking-widest text-text-muted underline-offset-4 hover:underline focus-visible:underline">Back to home</a>
    </x-card>
</x-layouts.app>
