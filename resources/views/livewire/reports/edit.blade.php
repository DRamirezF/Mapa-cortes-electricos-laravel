<div class="flex flex-col gap-6" x-data="{ radius: {{ $this->form->radius_km }} }">
    <header>
        <h1 class="text-2xl font-semibold tracking-tight text-text">Editar reporte</h1>
        <p class="mt-1 text-sm text-text-muted">Ajusta el radio, la duración y la descripción del corte.</p>
    </header>

    @if (session('status'))
        <p role="status" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">{{ session('status') }}</p>
    @endif

    @error('close')
        <p id="close-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">{{ $message }}</p>
    @enderror

    {{-- Desktop: map on the left, form panel on the right; stacked on mobile.
         The map keeps wire:ignore and one instance (WeakMap) across layouts. --}}
    <div class="grid gap-6 lg:grid-cols-2">
        {{-- Read-only preview of the report (D148, D165 reopened): the location is
             never edited (L136), so the map only centers on the report and draws its
             radius. The slider below moves the circle through the silent command
             `map:set-radius` without a request; the pin never moves. --}}
        <x-map
            mode="preview"
            x-ref="map"
            :lat="$this->outage->lat"
            :lng="$this->outage->lng"
            :radiusKm="$this->form->radius_km"
            class="h-80 lg:h-full min-h-80" />

        <form wire:submit="update" class="flex flex-col gap-5">
        {{-- Radius: deferred model (T20, never .live) and an Alpine-only preview
             (D173): the label follows the slider without a request, and the
             circle follows it through `map:set-radius`. --}}
        <div class="flex flex-col gap-1.5">
            <label for="form.radius_km" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Radio</label>
            <input
                id="form.radius_km"
                type="range"
                min="{{ $minRadius }}"
                max="{{ $maxRadius }}"
                step="{{ $minRadius }}"
                wire:model="form.radius_km"
                x-on:input="radius = Number($event.target.value); if ($refs.map) { $refs.map.dispatchEvent(new CustomEvent('map:set-radius', { detail: { km: radius } })); }"
                class="w-full accent-accent">
            <span data-radius-value x-text="radius.toLocaleString('es', { maximumFractionDigits: 1 }) + ' km'" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">{{ $this->form->radius_km }} km</span>
            <span class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Radio reportado: <x-radius :meters="$this->outage->radius_m" /></span>
            @error('form.radius_km')
                <p id="form.radius_km-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
            @enderror
        </div>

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

        {{-- The counter lives in Livewire (D151): every button is a request and
             the server computes the preview with the same semantics as
             UpdateOutage::resolveExpiry() (D24). --}}
        <div class="flex flex-col gap-3 rounded-[var(--radius)] border border-border p-3">
            {{-- hours is a signed delta here (D24): the Action applies it to the
                 stored expiry, while this block shows the accumulated result.
                 The big number is the accumulated hours; the expiry under it is
                 the server-computed preview. --}}
            @if ($this->form->duration_type === 'fixed')
                <div class="flex flex-col gap-1">
                    <p class="text-lg font-semibold text-text" data-hours-remaining>Faltan {{ $this->previewRemainingHours() }} h</p>
                    <p class="font-mono text-[11px] uppercase tracking-widest text-text-muted">
                        Vence <x-time :value="$this->previewExpiresAt()" />
                    </p>
                </div>

                {{-- Three groups in natural order (subtract, add, reset). Each
                     group is a 3-column grid so its buttons share one width. On
                     mobile they stack with a wide gap and 44 px touch targets,
                     and the add group is reversed (bigger step closest to the
                     thumb); from lg they spread with justify-between. --}}
                <div class="flex flex-col gap-6 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between">
                    <div class="grid shrink-0 grid-cols-3 gap-2">
                        <x-button wire:click="adjust(-12)" wire:loading.attr="disabled" wire:target="adjust(-12)" :disabled="! $this->canAdd(-12)" class="min-h-11 lg:min-h-0">−12 h</x-button>
                        <x-button wire:click="adjust(-6)" wire:loading.attr="disabled" wire:target="adjust(-6)" :disabled="! $this->canAdd(-6)" class="min-h-11 lg:min-h-0">−6 h</x-button>
                        <x-button wire:click="adjust(-1)" wire:loading.attr="disabled" wire:target="adjust(-1)" :disabled="! $this->canAdd(-1)" class="min-h-11 lg:min-h-0">−1 h</x-button>
                    </div>
                    {{-- max-lg:flex overrides the grid only on mobile: the three
                         buttons keep the same width through flex-1. --}}
                    <div class="grid shrink-0 grid-cols-3 gap-2 max-lg:flex max-lg:flex-row-reverse">
                        <x-button wire:click="adjust(1)" wire:loading.attr="disabled" wire:target="adjust(1)" :disabled="! $this->canAdd(1)" class="min-h-11 max-lg:flex-1 lg:min-h-0">+1 h</x-button>
                        <x-button wire:click="adjust(6)" wire:loading.attr="disabled" wire:target="adjust(6)" :disabled="! $this->canAdd(6)" class="min-h-11 max-lg:flex-1 lg:min-h-0">+6 h</x-button>
                        <x-button wire:click="adjust(12)" wire:loading.attr="disabled" wire:target="adjust(12)" :disabled="! $this->canAdd(12)" class="min-h-11 max-lg:flex-1 lg:min-h-0">+12 h</x-button>
                    </div>
                    {{-- Reset: a lightweight text link on mobile and the secondary
                         button from lg. One visible per breakpoint, same target.
                         max-lg:hidden cannot lose against the button's base
                         inline-flex: the variant only applies under lg. --}}
                    <button
                        type="button"
                        wire:click="resetHours"
                        wire:loading.attr="disabled"
                        wire:target="resetHours"
                        class="inline-flex min-h-11 items-center self-center text-sm text-text-muted underline underline-offset-4 hover:text-text lg:hidden">Reiniciar</button>
                    <x-button variant="secondary" wire:click="resetHours" wire:loading.attr="disabled" wire:target="resetHours" class="max-lg:hidden">Reiniciar</x-button>
                </div>

                @error('form.hours')
                    <p id="form.hours-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
                @enderror
            @else
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Vence</span>
                    <x-time :value="$this->previewExpiresAt()" />
                </div>

                {{-- Without the numeric field the error still has to be visible (REQ-04.5). --}}
                @error('form.hours')
                    <p id="form.hours-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
                @enderror
            @endif
        </div>

        <x-textarea
            name="form.description"
            label="Descripción (opcional)"
            wire:model="form.description"
            maxlength="{{ $maxDescription }}">{{ $this->form->description }}</x-textarea>

        <div class="flex flex-wrap items-center gap-3">
            <x-button type="submit" wire:loading.attr="disabled" wire:target="update">
                <span wire:loading.remove wire:target="update">Guardar cambios</span>
                <span wire:loading wire:target="update">Guardando…</span>
            </x-button>
            <x-button variant="secondary" wire:click="close" wire:loading.attr="disabled" wire:target="close">
                <span wire:loading.remove wire:target="close">La electricidad ha vuelto</span>
                <span wire:loading wire:target="close">Cerrando…</span>
            </x-button>
        </div>
    </form>
    </div>
</div>
