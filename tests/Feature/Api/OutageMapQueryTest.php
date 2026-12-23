<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Outage;
use App\Support\OutageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Shape of the public map query: bindings, projection and the exact second
 * filter (REQ-14..REQ-19, REQ-30).
 *
 * Expected red until C2: this branch has no /api/v1/outages route (A2 lives in
 * another branch) and no OutageController (C2), so every getJson here answers
 * 404 and no SQL with ST_MakeEnvelope is captured. These tests must stay red
 * until the controller exists; nothing here creates the route or controller.
 */
final class OutageMapQueryTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/outages?bbox=-58.45,-34.65,-58.30,-34.55';

    public function test_the_bbox_is_bound_and_never_interpolated(): void
    {
        $sql = null;
        $bindings = [];

        DB::listen(function ($query) use (&$sql, &$bindings): void {
            if (str_contains($query->sql, 'ST_MakeEnvelope')) {
                $sql = $query->sql;
                $bindings = $query->bindings;
            }
        });

        $this->getJson(self::URL)->assertOk();

        $this->assertNotNull($sql);
        // The bbox never reaches the SQL as text (S10): only placeholders.
        $this->assertStringNotContainsString('-58.45', $sql);
        // Reused fragment: one envelope per clause of the double filter (D114).
        $this->assertSame(2, substr_count($sql, 'ST_MakeEnvelope(?, ?, ?, ?, 4326)::geography'));

        $numeric = array_map(
            static fn (mixed $binding): float => (float) $binding,
            array_filter($bindings, 'is_numeric'),
        );

        // The four edges travel as bindings, plus the constant radius.
        $this->assertContains(-58.45, $numeric);
        $this->assertContains(-34.65, $numeric);
        $this->assertContains(-58.30, $numeric);
        $this->assertContains(-34.55, $numeric);
        $this->assertContains(OutageRules::MAX_RADIUS_M, $numeric);
    }

    public function test_the_projection_is_the_whitelist_without_user_id(): void
    {
        $sql = null;

        DB::listen(function ($query) use (&$sql): void {
            if (str_contains($query->sql, 'from "outages"') || str_contains($query->sql, 'from outages')) {
                $sql = $query->sql;
            }
        });

        Outage::factory()->create();
        $this->getJson(self::URL)->assertOk();

        $this->assertNotNull($sql);
        $this->assertStringContainsString('ST_Y(outages.location::geometry) as lat', $sql);
        $this->assertStringContainsString('ST_X(outages.location::geometry) as lng', $sql);
        $this->assertStringNotContainsString('user_id', $sql);
        $this->assertStringNotContainsString('outages.*', $sql);
        $this->assertStringNotContainsString('select *', strtolower($sql));
        $this->assertStringContainsString('limit', strtolower($sql));
    }

    public function test_the_second_filter_is_the_exact_radius_not_just_the_constant(): void
    {
        // Center ~18 km east of the bbox edge, radius 500 m.
        $far = Outage::factory()->covering(-34.60, -58.10, 500)->create();

        // With ONLY the constant prefilter (25 km) the row would pass...
        $withConstantOnly = Outage::query()->whereRaw(
            'ST_DWithin(location, ST_MakeEnvelope(?, ?, ?, ?, 4326)::geography, ?)',
            [-58.45, -34.65, -58.30, -34.55, OutageRules::MAX_RADIUS_M],
        )->pluck('id');

        $this->assertTrue($withConstantOnly->contains($far->id));

        // ...and the exact per-row radius filter discards it.
        $ids = $this->getJson(self::URL)->assertOk()->json('data.*.id');

        $this->assertNotContains($far->id, $ids);
    }

    public function test_the_limit_is_hard_capped_whatever_the_config_says(): void
    {
        config(['map.max_results' => 5000]);

        $sql = null;
        DB::listen(function ($query) use (&$sql): void {
            if (str_contains($query->sql, 'from "outages"') || str_contains($query->sql, 'from outages')) {
                $sql = $query->sql;
            }
        });

        $this->getJson(self::URL)->assertOk();

        // 1000 es el tope duro; +1 para detectar truncación.
        $this->assertStringContainsString('limit 1001', strtolower((string) $sql));
    }

    public function test_ties_are_broken_by_id_descending(): void
    {
        $this->freezeSecond();
        $a = Outage::factory()->covering(-34.60, -58.38, 1000)->create(['created_at' => now()]);
        $b = Outage::factory()->covering(-34.60, -58.38, 1000)->create(['created_at' => now()]);

        $ids = $this->getJson(self::URL)->assertOk()->json('data.*.id');
        $expected = collect([$a->id, $b->id])->sortDesc()->values()->all();

        $this->assertSame($expected, $ids);
    }
}
