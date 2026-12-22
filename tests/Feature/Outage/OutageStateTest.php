<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Enums\OutageStatus;
use App\Models\Outage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

final class OutageStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_expired_outage_is_not_active_even_with_active_status(): void
    {
        $this->freezeTime();
        $outage = Outage::factory()->expired()->create();

        $this->assertSame(OutageStatus::Active, $outage->status);
        $this->assertFalse($outage->isActive());
        $this->assertSame(0, Outage::active()->count());
    }

    public function test_active_scope_returns_only_future_active_outages(): void
    {
        $this->freezeTime();
        $active = Outage::factory()->active()->create();
        Outage::factory()->closed()->create();
        Outage::factory()->expired()->create();

        $found = Outage::active()->pluck('id');

        $this->assertCount(1, $found);
        $this->assertTrue($found->contains($active->id));
    }

    public function test_coordinates_are_floats_and_location_is_not_serialized(): void
    {
        $outage = Outage::factory()->create(['lat' => -34.6037, 'lng' => -58.3816]);

        $read = Outage::withCoordinates()->findOrFail($outage->id);

        $this->assertEqualsWithDelta(-34.6037, $read->lat, 0.000001);
        $this->assertEqualsWithDelta(-58.3816, $read->lng, 0.000001);

        $json = $read->toArray();

        $this->assertArrayHasKey('lat', $json);
        $this->assertArrayHasKey('lng', $json);
        $this->assertArrayNotHasKey('location', $json);
        $this->assertArrayNotHasKey('user_id', $json);
    }

    public function test_reading_coordinates_without_the_scope_fails_loud(): void
    {
        $outage = Outage::factory()->create();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Outage::withCoordinates()');

        Outage::findOrFail($outage->id)->lat;
    }

    public function test_an_outage_is_not_active_at_the_exact_expiry_instant(): void
    {
        $this->freezeSecond();

        // created_at = now, expires_at = +1 h: the CHECK expires_at > created_at
        // forbids creating the row with expires_at = now().
        $outage = Outage::factory()->active()->create(['expires_at' => now()->addHour()]);

        $this->travelTo($outage->expires_at);

        $fresh = $outage->fresh();

        // The boundary is > in active() and <= in due(): the exact instant belongs to due().
        $this->assertFalse($fresh->isActive());
        $this->assertTrue($fresh->isDue());
        $this->assertSame(OutageStatus::Expired, $fresh->effectiveStatus());
        $this->assertSame(0, Outage::active()->count());
        $this->assertSame(1, Outage::due()->count());
    }

    public function test_active_and_due_partition_every_active_status_row(): void
    {
        $this->freezeSecond();

        Outage::factory()->active()->create();
        Outage::factory()->expired()->create();
        $edge = Outage::factory()->active()->create(['expires_at' => now()->addHour()]);
        $closed = Outage::factory()->closed()->create();
        $expired = Outage::factory()->expired()->create(['status' => OutageStatus::Expired]);

        // At the edge instant the row belongs to due(), never to both scopes.
        $this->travelTo($edge->expires_at);

        $activeIds = Outage::active()->pluck('id');
        $dueIds = Outage::due()->pluck('id');

        // Every row persisted as Active is in exactly one of the two scopes.
        $this->assertSame(
            Outage::query()->where('status', OutageStatus::Active)->count(),
            $activeIds->count() + $dueIds->count(),
        );
        $this->assertSame([], $activeIds->intersect($dueIds)->values()->all());

        // Rows already Expired or Closed stay out of both scopes.
        foreach ([$closed, $expired] as $outage) {
            $this->assertFalse($activeIds->contains($outage->id));
            $this->assertFalse($dueIds->contains($outage->id));
        }

        // Invariant per row: effectiveStatus() === Active <=> isActive().
        Outage::query()->get()->each(function (Outage $outage): void {
            $this->assertSame(
                $outage->effectiveStatus() === OutageStatus::Active,
                $outage->isActive(),
            );
        });

        // Final statuses are reported as persisted, never as Active.
        $this->assertSame(OutageStatus::Closed, $closed->effectiveStatus());
        $this->assertSame(OutageStatus::Expired, $expired->effectiveStatus());
    }
}
