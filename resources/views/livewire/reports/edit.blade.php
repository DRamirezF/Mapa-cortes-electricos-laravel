<div class="flex flex-col gap-6">
    <header>
        <h1 class="text-2xl font-semibold tracking-tight text-text">Editar reporte</h1>
        <p class="mt-1 text-sm text-text-muted">Ajusta el radio, la duración y la descripción del corte.</p>
    </header>

    @if (session('status'))
        <p role="status" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">{{ session('status') }}</p>
    @endif

    {{-- No map here (D148): the location is never edited (L136). --}}
    <form class="flex flex-col gap-5">
        <div class="flex flex-col gap-1.5">
            <label for="form.radius_km" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Radio</label>
            <input
                id="form.radius_km"
                type="range"
                min="{{ $minRadius }}"
                max="{{ $maxRadius }}"
                step="{{ $minRadius }}"
                wire:model="form.radius_km"
                class="w-full accent-accent">
            <span class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Radio reportado: <x-radius :meters="$this->outage->radius_m" /></span>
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

            {{-- hours is a signed delta here (D24): the Action applies it to the stored expiry. --}}
            @if ($this->form->duration_type === 'fixed')
                <x-field
                    name="form.hours"
                    label="Ajuste de horas"
                    type="number"
                    wire:model="form.hours"
                    min="{{ -$maxHours }}"
                    max="{{ $maxHours }}" />
            @endif
        </div>

        <x-textarea
            name="form.description"
            label="Descripción (opcional)"
            wire:model="form.description"
            maxlength="{{ $maxDescription }}">{{ $this->form->description }}</x-textarea>
    </form>
</div>
