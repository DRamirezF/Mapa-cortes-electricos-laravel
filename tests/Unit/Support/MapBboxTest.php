<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\MapBbox;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class MapBboxTest extends TestCase
{
    public function test_from_string_parses_the_four_floats(): void
    {
        $bbox = MapBbox::fromString('-58.5,-34.7,-58.3,-34.5');

        $this->assertSame(-58.5, $bbox->minLng);
        $this->assertSame(-34.7, $bbox->minLat);
        $this->assertSame(-58.3, $bbox->maxLng);
        $this->assertSame(-34.5, $bbox->maxLat);
    }

    public function test_from_string_rejects_anything_that_is_not_four_parts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        MapBbox::fromString('-58.5,-34.7,-58.3');
    }

    public function test_ordered_requires_strictly_increasing_bounds(): void
    {
        $this->assertTrue(MapBbox::fromString('-1,-1,1,1')->isOrdered());
        $this->assertFalse(MapBbox::fromString('1,-1,-1,1')->isOrdered());
        $this->assertFalse(MapBbox::fromString('-1,1,1,-1')->isOrdered());
        $this->assertFalse(MapBbox::fromString('-1,-1,-1,1')->isOrdered());
    }

    public function test_in_range_checks_all_four_edges(): void
    {
        $this->assertTrue(MapBbox::fromString('-180,-90,180,90')->isInRange());
        $this->assertFalse(MapBbox::fromString('-180.1,-90,180,90')->isInRange());
        $this->assertFalse(MapBbox::fromString('-180,-90.1,180,90')->isInRange());
        $this->assertFalse(MapBbox::fromString('-180,-90,180.1,90')->isInRange());
        $this->assertFalse(MapBbox::fromString('-180,-90,180,90.1')->isInRange());
    }

    public function test_within_area_checks_area_and_span(): void
    {
        $this->assertTrue(MapBbox::fromString('-1,-1,1,1')->isWithinArea(4.0, 2.0));        // justo en el borde
        $this->assertFalse(MapBbox::fromString('-1.005,-1,1.005,1')->isWithinArea(4.0, 2.0)); // área 4.02
        $this->assertFalse(MapBbox::fromString('-0.005,-2,0.005,2')->isWithinArea(4.0, 2.0)); // área 0.04, span 4
        $this->assertFalse(MapBbox::fromString('-1,-1,1,1')->isWithinArea(0.0, 0.0));      // fail closed
    }
}
