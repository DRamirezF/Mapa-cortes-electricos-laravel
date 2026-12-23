<div class="flex flex-col gap-6">
    <header>
        <h1 class="text-2xl font-semibold tracking-tight text-text">Create report</h1>
        <p class="mt-1 text-sm text-text-muted">Pick the point on the map, the radius and how long the outage lasts.</p>
    </header>

    @if (session('status'))
        <p role="status" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">{{ session('status') }}</p>
    @endif

    @error('limit')
        <p id="limit-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">{{ $message }}</p>
    @enderror

    {{-- The picker bridge listens on this root for the bubbling
         map:point-selected event and re-sends the radius as a silent command.
         Inline object on purpose: `Alpine.data()` registered from the
         deferred Vite module arrives after Alpine initializes the tree. --}}
    <form
        wire:submit="save"
        class="flex flex-col gap-5"
        x-data="{
            pointListener: null,
            radius: {{ $this->form->radius_km }},
            init() {
                this.pointListener = (event) => this.selectPoint(event.detail ?? {});
                this.$el.addEventListener('map:point-selected', this.pointListener);
            },
            destroy() {
                this.$el.removeEventListener('map:point-selected', this.pointListener);
            },
            map() {
                return this.$refs.map ?? this.$el.querySelector('[data-map]');
            },
            slider() {
                return this.$refs.radius ?? this.$el.querySelector('[data-radius-slider]');
            },
            radiusKm() {
                const slider = this.slider();
                const km = slider ? Number(slider.value) : NaN;
                return Number.isFinite(km) ? km : null;
            },
            dispatchRadius(km) {
                const map = this.map();
                if (! map || ! Number.isFinite(km)) return;
                map.dispatchEvent(new CustomEvent('map:set-radius', { detail: { km } }));
            },
            selectPoint({ lat, lng }) {
                if (! Number.isFinite(lat) || ! Number.isFinite(lng)) return;
                this.$wire.setPoint(lat, lng);
                const km = this.radiusKm();
                if (km !== null) this.dispatchRadius(km);
            },
            previewRadius(value) {
                const km = Number(value);
                if (! Number.isFinite(km)) return;
                this.radius = km;
                this.dispatchRadius(km);
            }
        }"
    >
        <x-map mode="picker" x-ref="map" class="h-80" />

        @error('form.lat')
            <p id="form.lat-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
        @enderror
        @error('form.lng')
            <p id="form.lng-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
        @enderror

        @if ($nearbyCount > 0)
            <p role="status" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">
                {{ $nearbyCount === 1 ? 'There is already' : 'There are already' }} {{ $nearbyCount }} {{ $nearbyCount === 1 ? 'report' : 'reports' }} near that point.
            </p>
        @endif

        {{-- Radius: deferred model (T20, never .live) and Alpine-only preview;
             the bounds come from OutageRules, never hardcoded. --}}
        <div class="flex flex-col gap-1.5">
            <label for="form.radius_km" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Radius</label>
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
            <span data-radius-value x-text="radius.toLocaleString('en', { maximumFractionDigits: 1 }) + ' km'" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">{{ $this->form->radius_km }} km</span>
            @error('form.radius_km')
                <p id="form.radius_km-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col gap-1.5">
                <label for="form.duration_type" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Duration</label>
                <select id="form.duration_type" wire:model.live="form.duration_type" class="rounded-[var(--radius)] border border-border bg-bg px-3 py-2 text-sm text-text focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent-soft">
                    <option value="fixed">Fixed duration</option>
                    <option value="until_closed">Until I close it</option>
                </select>
                @error('form.duration_type')
                    <p id="form.duration_type-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-2 py-1 text-xs text-text">{{ $message }}</p>
                @enderror
            </div>

            @if ($this->form->duration_type === 'fixed')
                <x-field
                    name="form.hours"
                    label="Hours"
                    type="number"
                    wire:model="form.hours"
                    min="{{ $minHours }}"
                    max="{{ $maxHours }}"
                    x-on:change="
                        const clamped = Math.min({{ $maxHours }}, Math.max({{ $minHours }}, Number($event.target.value) || {{ $minHours }}));
                        $event.target.value = clamped;
                        $event.target.dispatchEvent(new Event('input', { bubbles: true }));
                    " />
            @endif
        </div>

        {{-- Description: the counter is Alpine-local (no request) and the
             maximum comes from OutageRules. --}}
        <div x-data="{ length: {{ mb_strlen($this->form->description) }} }" class="flex flex-col gap-1.5">
            <x-textarea
                name="form.description"
                label="Description (optional)"
                wire:model="form.description"
                maxlength="{{ $maxDescription }}"
                x-on:input="length = $event.target.value.length">{{ $this->form->description }}</x-textarea>
            <span class="self-end font-mono text-[11px] uppercase tracking-widest text-text-muted">
                <span x-text="length">{{ mb_strlen($this->form->description) }}</span>/{{ $maxDescription }}
            </span>
        </div>

        <div class="flex items-center gap-3">
            <x-button type="submit" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">Save report</span>
                <span wire:loading wire:target="save">Saving…</span>
            </x-button>
        </div>
    </form>
</div>
