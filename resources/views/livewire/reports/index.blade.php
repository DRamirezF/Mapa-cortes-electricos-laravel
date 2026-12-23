<div class="flex flex-col gap-6">
    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold tracking-tight text-text">Mis reportes</h1>
            <p class="mt-1 text-sm text-text-muted">Tus cortes activos y anteriores, con su estado y tiempo restante.</p>
        </div>
        <a href="{{ route('reports.create') }}" class="inline-flex items-center justify-center rounded-[var(--radius)] border border-accent bg-accent px-4 py-2 text-sm font-semibold text-white transition hover:bg-accent-soft hover:text-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">Crear reporte</a>
    </header>

    @if (session('status'))
        <p role="status" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">{{ session('status') }}</p>
    @endif

    @error('close')
        <p id="close-error" role="alert" class="w-fit rounded-[var(--radius)] bg-accent-soft px-3 py-2 text-sm text-text">{{ $message }}</p>
    @enderror

    @if ($this->outages->isEmpty())
        <x-card class="flex flex-col items-center gap-4 py-10 text-center">
            <p class="text-sm text-text-muted">Todavía no tienes reportes.</p>
            <a href="{{ route('reports.create') }}" data-empty-cta class="inline-flex items-center justify-center rounded-[var(--radius)] border border-accent bg-accent px-4 py-2 text-sm font-semibold text-white transition hover:bg-accent-soft hover:text-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">Crear reporte</a>
        </x-card>
    @else
        <ul class="mt-2 flex flex-col gap-3">
            @foreach ($this->outages as $outage)
                {{-- Stable key by model id: the morph updates the right row when one is removed (LW-03). --}}
                <li wire:key="outage-{{ $outage->id }}" data-outage-row>
                    <x-card class="flex flex-wrap items-start justify-between gap-3">
                        <div class="flex min-w-0 flex-col gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <x-outage-status :outage="$outage" />
                                <x-remaining-time :outage="$outage" />
                            </div>

                            <p class="text-sm text-text">{{ $outage->description ?: 'Sin descripción.' }}</p>

                            <p class="font-mono text-[11px] uppercase tracking-widest text-text-muted">
                                Reportado <x-time :value="$outage->created_at" />
                            </p>
                        </div>

                        {{-- Both actions live together on the right; on mobile the
                             block wraps under the report info, never mid-group. --}}
                        <div class="flex flex-wrap items-center justify-end gap-2">
                            {{-- Only a report that can still be edited links to the edit page. --}}
                            @if ($outage->effectiveStatus() === \App\Enums\OutageStatus::Active)
                                <a href="{{ route('reports.edit', $outage) }}" class="inline-flex items-center justify-center rounded-[var(--radius)] border border-border bg-bg px-4 py-2 text-sm font-medium text-text transition hover:bg-accent-soft focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">Editar</a>
                            @endif

                            @if ($outage->effectiveStatus() !== \App\Enums\OutageStatus::Closed)
                                <div class="flex items-center gap-2">
                                    <x-button wire:click="close('{{ $outage->id }}')" wire:loading.attr="disabled" wire:loading.remove wire:target="close('{{ $outage->id }}')" variant="primary">La electricidad ha vuelto</x-button>
                                    <span wire:loading wire:target="close('{{ $outage->id }}')" class="font-mono text-[11px] uppercase tracking-widest text-text-muted">Cerrando…</span>
                                </div>
                            @endif
                        </div>
                    </x-card>
                </li>
            @endforeach
        </ul>

        <div>
            {{ $this->outages->links('components.pagination') }}
        </div>
    @endif
</div>
