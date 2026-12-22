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
}
