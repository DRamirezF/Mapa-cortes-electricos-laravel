<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Actions\Outages\CloseOutage;
use App\Actions\Outages\CreateOutage;
use App\Actions\Outages\ExpireOutage;
use App\Actions\Outages\UpdateOutage;
use App\Data\OutageData;
use App\Data\OutageUpdateData;
use App\Enums\DurationType;
use App\Models\Outage;
use App\Models\User;
use App\Support\MapBbox;
use App\Support\OutageMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cache grid of the public map (REQ-24, REQ-25).
 *
 * The bbox is rounded OUTWARD to a 0.01 deg grid, so the cached cell always
 * CONTAINS the visible one: an outage on the edge never disappears. The key
 * uses integer indices (hundredths of a degree), so float formatting does not
 * change it and -0.0 lands on 0.
 */
final class OutageMapCacheTest extends TestCase
{
    use RefreshDatabase;

    private const BBOX = '-58.45,-34.65,-58.30,-34.55';

    private const URL = '/api/v1/outages?bbox='.self::BBOX;

    /** @var list<string> */
    private const BBOXES = [
        '-58.45,-34.65,-58.30,-34.55',
        '-58.384,-34.606,-58.382,-34.604',
        '-0.005,-0.005,0.005,0.005',
        '-73.9999,-54.0001,-73.0001,-54.9999',
        '0,0,0.001,0.001',
        // Edges a ~1e-9 de la grilla: el error del cociente no puede achicar la celda.
        '-58.300000001,-34.55000001,-58.29999999,-34.5499999',
    ];

    public function test_the_rounded_bbox_always_contains_the_visible_one(): void
    {
        foreach (self::BBOXES as $value) {
            $visible = MapBbox::fromString($value);
            $cell = OutageMapCache::rounded($visible);

            $this->assertLessThanOrEqual($visible->minLng, $cell->minLng, "minLng of {$value}");
            $this->assertLessThanOrEqual($visible->minLat, $cell->minLat, "minLat of {$value}");
            $this->assertGreaterThanOrEqual($visible->maxLng, $cell->maxLng, "maxLng of {$value}");
            $this->assertGreaterThanOrEqual($visible->maxLat, $cell->maxLat, "maxLat of {$value}");
        }
    }

    public function test_the_key_is_the_expected_literal(): void
    {
        $cell = OutageMapCache::rounded(MapBbox::fromString('-58.384,-34.606,-58.382,-34.604'));

        $this->assertEqualsWithDelta(-58.39, $cell->minLng, 1e-9);
        $this->assertEqualsWithDelta(-34.61, $cell->minLat, 1e-9);
        $this->assertEqualsWithDelta(-58.38, $cell->maxLng, 1e-9);
        $this->assertEqualsWithDelta(-34.60, $cell->maxLat, 1e-9);

        $this->assertSame(
            'outages:map:0:-5839,-3461,-5838,-3460',
            OutageMapCache::key(MapBbox::fromString('-58.384,-34.606,-58.382,-34.604')),
        );
    }

    public function test_a_bbox_inside_the_same_cell_shares_the_key(): void
    {
        $this->assertSame(
            OutageMapCache::key(MapBbox::fromString('-58.45,-34.65,-58.30,-34.55')),
            OutageMapCache::key(MapBbox::fromString('-58.444,-34.644,-58.304,-34.554')),
        );
    }

    public function test_a_larger_bbox_gets_a_different_key(): void
    {
        $this->assertNotSame(
            OutageMapCache::key(MapBbox::fromString('-58.45,-34.65,-58.30,-34.55')),
            OutageMapCache::key(MapBbox::fromString('-58.50,-34.70,-58.25,-34.50')),
        );
    }

    public function test_negative_zero_is_the_same_cell_as_zero(): void
    {
        // Integer indices normalize -0.0 to 0: no "-0" ever reaches the key.
        $this->assertSame(
            OutageMapCache::key(MapBbox::fromString('0,0,0.001,0.001')),
            OutageMapCache::key(MapBbox::fromString('-0.0,0,0.001,0.001')),
        );
    }

    public function test_flushing_changes_the_key_and_the_new_version_is_stable(): void
    {
        $bbox = MapBbox::fromString('-58.45,-34.65,-58.30,-34.55');
        $before = OutageMapCache::key($bbox);

        OutageMapCache::flush();
        $after = OutageMapCache::key($bbox);

        $this->assertNotSame($before, $after);
        // The new UUID version is stable until the next flush.
        $this->assertSame($after, OutageMapCache::key($bbox));
        $this->assertNotNull(Cache::get('outages:map:version'));
    }

    public function test_a_repeated_bbox_is_served_from_the_cache(): void
    {
        Outage::factory()->covering(-34.60, -58.38, 1000)->create();
        $this->getJson(self::URL)->assertOk();

        $queries = $this->countOutageQueries();

        $this->getJson(self::URL)->assertOk();
        $this->assertSame(0, $queries());

        $this->getJson('/api/v1/outages?bbox=-70,-40,-69,-39')->assertOk();
        $this->assertSame(1, $queries());
    }

    public function test_the_cached_payload_survives_a_strict_unserialize(): void
    {
        Outage::factory()->covering(-34.60, -58.38, 1000)->create();
        $this->getJson(self::URL)->assertOk();

        $cached = Cache::get(OutageMapCache::key(MapBbox::fromString(self::BBOX)));

        $this->assertIsArray($cached);
        // Simulates Redis with serializable_classes=false (config/cache.php):
        // if the cache stored models, this would return __PHP_Incomplete_Class.
        $this->assertSame($cached, unserialize(serialize($cached), ['allowed_classes' => false]));
    }

    public function test_creating_updating_and_closing_invalidate_the_cache(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        // Prime the cache with an empty result: the next reads must not hit it.
        $this->assertSame([], $this->getJson(self::URL)->assertOk()->json('data'));

        $outage = app(CreateOutage::class)->handle($user, new OutageData(
            lat: -34.60,
            lng: -58.38,
            radiusKm: 1.0,
            durationType: DurationType::Fixed,
            hours: 6,
            description: 'Corte nuevo',
        ));

        $this->assertCount(1, $this->getJson(self::URL)->assertOk()->json('data'));

        app(UpdateOutage::class)->handle($user, $outage, new OutageUpdateData(
            durationType: DurationType::Fixed,
            hours: 1,
            radiusKm: 2.0,
            description: 'actualizado',
        ));

        $item = $this->getJson(self::URL)->assertOk()->json('data.0');
        $this->assertSame('actualizado', $item['description']);
        $this->assertSame(2000, $item['radius_m']);

        app(CloseOutage::class)->handle($user, $outage);

        $this->assertSame([], $this->getJson(self::URL)->assertOk()->json('data'));
    }

    public function test_expiring_rows_bumps_the_version_only_when_something_changed(): void
    {
        $this->freezeSecond();
        Outage::factory()->covering(-34.60, -58.38, 1000)->expired()->create();

        $bbox = MapBbox::fromString(self::BBOX);
        $before = OutageMapCache::key($bbox);

        // One due row: the bulk UPDATE affects it and the version must change.
        $this->assertSame(1, app(ExpireOutage::class)->handle());
        $afterFirst = OutageMapCache::key($bbox);
        $this->assertNotSame($before, $afterFirst);

        // Nothing left to expire: no flush, so the version stays put.
        $this->assertSame(0, app(ExpireOutage::class)->handle());
        $this->assertSame($afterFirst, OutageMapCache::key($bbox));
    }

    /**
     * @return callable(): int
     */
    private function countOutageQueries(): callable
    {
        $count = 0;

        DB::listen(function ($query) use (&$count): void {
            if (str_contains($query->sql, 'outages')) {
                $count++;
            }
        });

        return function () use (&$count): int {
            return $count;
        };
    }
}
