@props(['outage'])

@php
    // One source: expires_at in UTC (D162). The browser formats it; the
    // server still enforces the expiry (M05), so exactness here is not critical.
    $status = $outage->effectiveStatus();
    $closed = $status === \App\Enums\OutageStatus::Closed;
    $expired = $status === \App\Enums\OutageStatus::Expired;
    $untilClosed = $outage->duration_type === \App\Enums\DurationType::UntilClosed;
    $utc = \Illuminate\Support\Carbon::make($outage->expires_at)->utc();
@endphp

@if ($closed)
    <span class="font-mono text-xs text-text-muted">La electricidad ha vuelto</span>
@elseif ($expired)
    <span class="font-mono text-xs text-text-muted">Vencido</span>
@elseif ($untilClosed)
    <span class="font-mono text-xs text-text-muted">hasta que se cierre</span>
@else
    {{-- Contract with app.js: data-countdown + datetime, re-synced after the
         morph through the countdown:sync event (JS-07). --}}
    <time
        datetime="{{ $utc->format('Y-m-d\TH:i:s\Z') }}"
        data-countdown
        x-data="{
            interval: null,
            init() {
                this.paint();
                this.interval = setInterval(() => this.paint(), 30000);
            },
            destroy() {
                clearInterval(this.interval);
            },
            sync() {
                this.paint();
            },
            paint() {
                const date = new Date(this.$el.getAttribute('datetime'));
                if (Number.isNaN(date.getTime())) return;
                const remaining = date.getTime() - Date.now();
                if (0 >= remaining) {
                    this.$el.textContent = 'Vencido';
                    clearInterval(this.interval);
                    return;
                }
                const totalMinutes = Math.max(1, Math.round(remaining / 60000));
                const hours = Math.floor(totalMinutes / 60);
                const minutes = totalMinutes % 60;
                this.$el.textContent = hours === 0
                    ? `${minutes} min`
                    : (minutes === 0 ? `${hours} h` : `${hours} h ${minutes} min`);
            }
        }"
        x-on:countdown:sync="sync()"
        class="font-mono text-xs text-text-muted"
    >{{ $utc->format('Y-m-d H:i') }} UTC</time>
@endif
