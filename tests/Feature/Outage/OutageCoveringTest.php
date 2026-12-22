<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Models\Outage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * scopeCovering: the outage circle is measured in meters and only active
 * outages count (D05, T17). Roughly 0.009 degrees of latitude is 1 km.
 */
final class OutageCoveringTest extends TestCase
{
    use RefreshDatabase;

    private const float LAT = -34.6037;

    private const float LNG = -58.3816;

    public function test_an_active_circle_is_found_from_a_point_inside_it(): void
    {
        $this->freezeSecond();
        $near = Outage::factory()->covering(self::LAT, self::LNG, 2000)->create();

        // ~1 km north of the center: inside a 2 km radius.
        $found = Outage::covering(self::LAT + 0.009, self::LNG)->pluck('id');

        $this->assertTrue($found->contains($near->id));
    }

    public function test_a_far_circle_is_not_found_from_the_point(): void
    {
        $this->freezeSecond();
        // ~20 km away with a 500 m radius: it cannot reach the point.
        $far = Outage::factory()->covering(self::LAT + 0.18, self::LNG, 500)->create();

        $found = Outage::covering(self::LAT, self::LNG)->pluck('id');

        $this->assertFalse($found->contains($far->id));
    }

    public function test_a_point_outside_the_radius_is_not_found(): void
    {
        $this->freezeSecond();
        // ~10 km from a 2 km radius: clearly outside.
        $outage = Outage::factory()->covering(self::LAT, self::LNG, 2000)->create();

        $found = Outage::covering(self::LAT + 0.09, self::LNG)->pluck('id');

        $this->assertFalse($found->contains($outage->id));
    }

    public function test_expired_and_closed_outages_are_excluded_even_when_they_cover_the_point(): void
    {
        $this->freezeSecond();
        $expired = Outage::factory()->covering(self::LAT, self::LNG, 2000)->expired()->create();
        $closed = Outage::factory()->covering(self::LAT, self::LNG, 2000)->closed()->create();

        // Geometrically both circles do cover the point: the exclusion must
        // come from the active filter, not from the distance.
        $geometricallyCovering = Outage::query()
            ->whereRaw(
                'ST_Distance(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) <= radius_m',
                [self::LNG, self::LAT],
            )
            ->pluck('id');

        $this->assertTrue($geometricallyCovering->contains($expired->id));
        $this->assertTrue($geometricallyCovering->contains($closed->id));

        $found = Outage::covering(self::LAT, self::LNG)->pluck('id');

        $this->assertFalse($found->contains($expired->id));
        $this->assertFalse($found->contains($closed->id));
    }
}
