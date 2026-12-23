<x-layouts.app title="Register" :centered="true">
    <x-card class="mx-auto w-full max-w-md">
        <h1 class="text-2xl font-semibold tracking-tight text-text">Register</h1>
        <p class="mt-1 text-sm text-text-muted">Sign up to report power outages.</p>

        <form method="POST" action="{{ route('register.store') }}" novalidate data-required-form class="mt-6 flex flex-col gap-4">
            @csrf
            <div class="flex flex-col gap-1.5">
                <x-field name="name" label="Name" autocomplete="name" required :value="is_string(old('name')) ? old('name') : ''" />
                <p id="name-client-error" data-client-error="name" hidden class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text"></p>
            </div>
            <div class="flex flex-col gap-1.5">
                <x-field name="email" label="Email" type="email" autocomplete="username" required :value="is_string(old('email')) ? old('email') : ''" />
                <p id="email-client-error" data-client-error="email" hidden class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text"></p>
            </div>
            <div class="flex flex-col gap-2">
                <div class="flex flex-col gap-1.5">
                    <x-field name="password" label="Password" type="password" autocomplete="new-password" required minlength="8" />
                    <p id="password-client-error" data-client-error="password" hidden class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text"></p>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <p class="text-xs text-text-muted">At least 8 characters.</p>
                    <button type="button" data-password-toggle="password" aria-pressed="false" class="font-mono text-[11px] uppercase tracking-widest text-text-muted underline-offset-4 hover:underline focus-visible:underline">Show</button>
                </div>
            </div>
            <div class="flex flex-col gap-2">
                <div class="flex flex-col gap-1.5">
                    <x-field name="password_confirmation" label="Confirm password" type="password" autocomplete="new-password" required minlength="8" />
                    <p id="password_confirmation-client-error" data-client-error="password_confirmation" hidden class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text"></p>
                </div>
                <div class="flex justify-end">
                    <button type="button" data-password-toggle="password_confirmation" aria-pressed="false" class="font-mono text-[11px] uppercase tracking-widest text-text-muted underline-offset-4 hover:underline focus-visible:underline">Show</button>
                </div>
            </div>

            <x-button type="submit" class="w-full">Register</x-button>
        </form>

        <p class="mt-6 text-center text-sm text-text-muted">
            Already have an account?
            <a href="{{ route('login') }}" class="mx-auto mt-1 block w-fit text-text underline-offset-4 hover:underline focus-visible:underline">Log in</a>
        </p>
        <a href="{{ url('/') }}" class="mx-auto mt-8 block w-fit font-mono text-[11px] uppercase tracking-widest text-text-muted underline-offset-4 hover:underline focus-visible:underline">Back to home</a>
    </x-card>
</x-layouts.app>
