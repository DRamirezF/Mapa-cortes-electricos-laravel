<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Actions\Outages\CreateOutage;
use App\Data\OutageData;
use App\Enums\OutageStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CreateOutageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A payload shaped like the validated array the form/API would hand over.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function data(array $overrides = []): OutageData
    {
        return OutageData::fromArray([
            'lat' => -34.6037,
            'lng' => -58.3816,
            'radius_km' => 5.0,
            'duration_type' => 'fixed',
            'hours' => 6,
            'description' => 'Corte de prueba',
            ...$overrides,
        ]);
    }

    public function test_it_creates_an_outage_using_server_owned_values(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        $outage = (new CreateOutage)->handle($user, $this->data());

        $this->assertTrue(Str::isUlid($outage->id));
        $this->assertSame(26, strlen($outage->id));
        $this->assertSame($user->id, $outage->user_id);
        $this->assertSame(OutageStatus::Active, $outage->status);
        $this->assertSame(5000, $outage->radius_m);
        $this->assertSame('Corte de prueba', $outage->description);
        $this->assertTrue($outage->created_at->equalTo(now()));
        $this->assertTrue($outage->expires_at->equalTo(now()->addHours(6)));
    }

    public function test_until_closed_expires_seventy_two_hours_after_creation(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        $outage = (new CreateOutage)->handle($user, $this->data([
            'duration_type' => 'until_closed',
            'hours' => null,
        ]));

        $this->assertTrue($outage->expires_at->equalTo(now()->addHours(72)));
    }

    public function test_it_ignores_trust_fields_sent_in_the_payload(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $outage = (new CreateOutage)->handle($owner, $this->data([
            'user_id' => $intruder->id,
            'status' => OutageStatus::Closed->value,
            'expires_at' => now()->addHours(48)->toIso8601String(),
        ]));

        $this->assertSame($owner->id, $outage->user_id);
        $this->assertSame(OutageStatus::Active, $outage->status);
        $this->assertTrue($outage->expires_at->equalTo(now()->addHours(6)));
    }

    public function test_it_stores_the_location_in_lng_lat_order(): void
    {
        $user = User::factory()->create();

        $outage = (new CreateOutage)->handle($user, $this->data([
            'lat' => -34.6037,
            'lng' => -58.3816,
        ]));

        $row = DB::selectOne(
            'select ST_Y(location::geometry) as lat, ST_X(location::geometry) as lng from outages where id = ?',
            [$outage->id],
        );

        $this->assertEqualsWithDelta(-34.6037, (float) $row->lat, 0.000001);
        $this->assertEqualsWithDelta(-58.3816, (float) $row->lng, 0.000001);
    }

    public function test_two_creations_get_different_ids(): void
    {
        $user = User::factory()->create();
        $action = new CreateOutage;

        $first = $action->handle($user, $this->data());
        $second = $action->handle($user, $this->data());

        $this->assertNotSame($first->id, $second->id);
    }
}
