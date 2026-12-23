<?php

declare(strict_types=1);

namespace Tests\Unit\Data;

use App\Data\OutageData;
use PHPUnit\Framework\TestCase;

final class OutageDataTest extends TestCase
{
    public function test_kilometers_from_meters_round_trips(): void
    {
        foreach ([0.5, 0.7, 1.25, 5.0, 12.5, 25.0] as $kilometers) {
            $this->assertSame(
                $kilometers,
                OutageData::kilometersFromMeters(OutageData::metersFromKilometers($kilometers)),
            );
        }
    }
}
