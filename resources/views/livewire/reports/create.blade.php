<div class="flex flex-col gap-6">
    <header>
        <h1 class="text-2xl font-semibold tracking-tight text-text">Crear reporte</h1>
        <p class="mt-1 text-sm text-text-muted">Elige el punto en el mapa, el radio y cuánto dura el corte.</p>
    </header>

    @if (session('status'))
        <p role="status" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">{{ session('status') }}</p>
    @endif

    @error('limit')
        <p id="limit-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">{{ $message }}</p>
    @enderror

    {{-- The picker bridge (app.js) listens on this root for the bubbling
         map:point-selected event and re-sends the radius as a silent command. --}}
    <form wire:submit="save" class="flex flex-col gap-5" x-data="outagePicker">
        <x-map mode="picker" x-ref="map" class="h-80" />

        @error('form.lat')
            <p id="form.lat-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
        @enderror
        @error('form.lng')
            <p id="form.lng-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
        @enderror

        @if ($nearbyCount > 0)
            <p role="status" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">
                Ya hay {{ $nearbyCount }} {{ $nearbyCount === 1 ? 'corte reportado' : 'cortes reportados' }} cerca de ese punto.
            </p>
        @endif

        {{-- Radius: deferred model (T20, never .live) and Alpine-only preview;
             the bounds come from OutageRules, never hardcoded. --}}
        <div class="flex flex-col gap-1.5">
            <label for="form.radius_km" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Radio</label>
            <input
                id="form.radius_km"
                type="range"
                x-ref="radius"
                min="{{ $minRadius }}"
                max="{{ $maxRadius }}"
                step="{{ $minRadius }}"
                wire:model="form.radius_km"
                x-on:input="previewRadius($event.target.value)"
                class="w-full accent-accent">
            <span data-radius-value class="font-mono text-[11px] uppercase tracking-widest text-text-muted">{{ $this->form->radius_km }} km</span>
            @error('form.radius_km')
                <p id="form.radius_km-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col gap-1.5">
                <label for="form.duration_type" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Duración</label>
                <select id="form.duration_type" wire:model.live="form.duration_type" class="rounded-[var(--radius)] border border-border bg-bg px-3 py-2 text-sm text-text focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft">
                    <option value="fixed">Duración fija</option>
                    <option value="until_closed">Hasta que lo cierre</option>
                </select>
                @error('form.duration_type')
                    <p id="form.duration_type-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
                @enderror
            </div>

            @if ($this->form->duration_type === 'fixed')
                <x-field name="form.hours" label="Horas" type="number" wire:model="form.hours" min="{{ $minHours }}" max="{{ $maxHours }}" />
            @endif
        </div>

        {{-- Description: the counter is Alpine-local (no request) and the
             maximum comes from OutageRules. --}}
        <div x-data="{ length: {{ mb_strlen($this->form->description) }} }" class="flex flex-col gap-1.5">
            <x-textarea
                name="form.description"
                label="Descripción (opcional)"
                wire:model="form.description"
                maxlength="{{ $maxDescription }}"
                x-on:input="length = $event.target.value.length">{{ $this->form->description }}</x-textarea>
            <span class="self-end font-mono text-[11px] uppercase tracking-widest text-text-muted">
                <span x-text="length">{{ mb_strlen($this->form->description) }}</span>/{{ $maxDescription }}
            </span>
        </div>

        <div class="flex items-center gap-3">
            <x-button type="submit" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">Guardar reporte</span>
                <span wire:loading wire:target="save">Guardando…</span>
            </x-button>
        </div>
    </form>
</div>
