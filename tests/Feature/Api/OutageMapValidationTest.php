<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Outage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Validation of the public map bbox (REQ-02..REQ-08).
 *
 * The route and controller arrive in A2/C2, so the failure stays until
 * C2: before A2 the response is 404 and, between A2 and C2, it can be a 500 if the
 * route exists but the controller is not yet complete (documented red
 * en tasks.md, T-A3).
 */
final class OutageMapValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Outage::factory()->create();
    }

    private function mapUrl(string $bbox): string
    {
        return '/api/v1/outages?bbox='.urlencode($bbox);
    }

    public function test_missing_bbox_is_422(): void
    {
        $this->getJson('/api/v1/outages')
            ->assertStatus(422)
            ->assertJsonPath('message', 'The bbox parameter is required.')
            ->assertJsonPath('errors.bbox.0', 'The bbox parameter is required.');
    }

    public function test_empty_bbox_is_422(): void
    {
        $this->getJson($this->mapUrl(''))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'The bbox parameter is required.');
    }

    public function test_valid_bbox_is_rejected_when_the_area_cap_is_misconfigured(): void
    {
        // Fail closed: without a positive area cap, even a valid bbox is rejected.
        config(['map.max_bbox_area' => 0]);

        $this->getJson($this->mapUrl('-1,-1,1,1'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'The visible area is too large; zoom the map in.');
    }

    public function test_malformed_bbox_is_422(): void
    {
        // "1,2,3,4\n" is not tested: Laravel's TrimStrings middleware strips the
        // trailing newline before validation, so the regex never sees it raw.
        // The pattern still ends in /D as defense in depth.
        $malformed = ['abc', '1,2,3', '1,2,3,4,5', '1, 2, 3, 4', '1;2;3;4', '1.2.3.4', '+1,2,3,4', '1e2,0,1,0', "1,2\n3,4"];

        foreach ($malformed as $bbox) {
            $this->getJson($this->mapUrl($bbox))
                ->assertStatus(422)
                ->assertJsonValidationErrors('bbox')
                ->assertJsonPath('errors.bbox.0', 'The bbox must have the format minLng,minLat,maxLng,maxLat.');
        }
    }

    public function test_out_of_range_bbox_is_422(): void
    {
        $outOfRange = ['0,0,181,1', '-180.5,-90,-179,90', '0,0,1,91', '-181,0,0,1', '0,-91,1,0'];

        foreach ($outOfRange as $bbox) {
            $this->getJson($this->mapUrl($bbox))
                ->assertStatus(422)
                ->assertJsonValidationErrors('bbox')
                ->assertJsonPath('errors.bbox.0', 'The bbox is out of range: latitude -90..90 and longitude -180..180.');
        }
    }

    public function test_inverted_or_degenerate_bbox_is_422(): void
    {
        $inverted = ['1,0,-1,1', '0,1,1,-1', '1,1,1,1'];

        foreach ($inverted as $bbox) {
            $this->getJson($this->mapUrl($bbox))
                ->assertStatus(422)
                ->assertJsonValidationErrors('bbox')
                ->assertJsonPath('errors.bbox.0', 'The bbox must satisfy minLng < maxLng and minLat < maxLat.');
        }
    }

    public function test_bbox_over_the_area_cap_is_422(): void
    {
        // 360 × 180 = 64 800 degrees², far above the cap of 4.
        $this->getJson($this->mapUrl('-180,-90,180,90'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'The visible area is too large; zoom the map in.');
    }

    public function test_thin_global_bbox_is_422_by_span_even_with_a_small_area(): void
    {
        // Area 360 × 0.01 = 3.6 (under the cap of 4) but span 360 (over the cap of 2):
        // the span cap must catch it on its own.
        $this->getJson($this->mapUrl('-180,-0.005,180,0.005'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'The visible area is too large; zoom the map in.');
    }

    public function test_bbox_at_both_caps_is_accepted(): void
    {
        // Area 2 × 2 = 4 and span 2: exactly at both caps (the edge is accepted).
        $this->getJson($this->mapUrl('-1,-1,1,1'))
            ->assertOk();
    }

    public function test_overlong_bbox_is_422(): void
    {
        // Valid shape (four numbers) but over 80 characters: the
        // error must be the length error, not the format error.
        $overlong = '-123.'.str_repeat('1', 20)
            .',-90.'.str_repeat('1', 20)
            .',123.'.str_repeat('1', 20)
            .',89.'.str_repeat('1', 20);

        $this->getJson($this->mapUrl($overlong))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'The bbox is too long.');
    }

    public function test_bbox_with_sql_metacharacters_is_422_and_the_table_survives(): void
    {
        $this->getJson($this->mapUrl('1);DROP TABLE outages;--'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'The bbox must have the format minLng,minLat,maxLng,maxLat.');

        $this->assertTrue(Schema::hasTable('outages'));
        $this->assertDatabaseCount('outages', 1);
    }
}
