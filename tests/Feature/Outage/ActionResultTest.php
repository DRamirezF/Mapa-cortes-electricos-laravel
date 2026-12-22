<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Actions\Outages\CloseOutage;
use App\Actions\Outages\CreateOutage;
use App\Actions\Outages\UpdateOutage;
use App\Data\OutageData;
use App\Data\OutageUpdateData;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Actions return a usable model: M09 should not have to re-query to read
 * the coordinates (D105).
 */
final class ActionResultTest extends TestCase
{
    use RefreshDatabase;

    private const LAT = -34.6037;

    private const LNG = -58.3816;

    public function test_create_returns_the_outage_with_coordinates(): void
    {
        $user = User::factory()->create();

        $outage = (new CreateOutage)->handle($user, OutageData::fromArray([
            'lat' => self::LAT,
            'lng' => self::LNG,
            'radius_km' => 5,
            'duration_type' => 'fixed',
            'hours' => 6,
            'description' => null,
        ]));

        $this->assertCoordinates($outage);
    }

    public function test_update_returns_the_outage_with_coordinates(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->active()->for($user)->create([
            'lat' => self::LAT,
            'lng' => self::LNG,
        ]);

        $updated = (new UpdateOutage)->handle($user, $outage, OutageUpdateData::fromArray([
            'radius_km' => 7.5,
            'duration_type' => 'fixed',
            'hours' => 2,
            'description' => 'Editado',
        ]));

        $this->assertCoordinates($updated);
    }

    public function test_close_returns_the_outage_with_coordinates(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->active()->for($user)->create([
            'lat' => self::LAT,
            'lng' => self::LNG,
        ]);

        $closed = (new CloseOutage)->handle($user, $outage);

        $this->assertCoordinates($closed);
    }

    private function assertCoordinates(Outage $outage): void
    {
        $this->assertEqualsWithDelta(self::LAT, $outage->lat, 0.000001);
        $this->assertEqualsWithDelta(self::LNG, $outage->lng, 0.000001);
    }
}
