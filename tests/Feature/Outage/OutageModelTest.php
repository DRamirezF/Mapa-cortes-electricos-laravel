<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Enums\DurationType;
use App\Enums\OutageStatus;
use App\Models\Outage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OutageModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_creates_an_outage_from_lat_lng(): void
    {
        $outage = Outage::factory()->create(['lat' => -34.6037, 'lng' => -58.3816]);

        $this->assertTrue(Str::isUlid($outage->id));

        $coordinates = DB::selectOne(
            'select ST_Y(location::geometry) as lat, ST_X(location::geometry) as lng from outages where id = ?',
            [$outage->id],
        );

        $this->assertEqualsWithDelta(-34.6037, (float) $coordinates->lat, 0.000001);
        $this->assertEqualsWithDelta(-58.3816, (float) $coordinates->lng, 0.000001);
        $this->assertSame(1000, $outage->radius_m);
        $this->assertSame(DurationType::Fixed, $outage->duration_type);
        $this->assertSame(OutageStatus::Active, $outage->status);
    }

    public function test_outages_table_has_the_expected_indexes_and_constraints(): void
    {
        $indexes = collect(DB::select("select indexname from pg_indexes where tablename = 'outages'"))
            ->pluck('indexname');

        $this->assertContains('outages_location_gist', $indexes);
        $this->assertContains('outages_status_expires_at_index', $indexes);
        $this->assertContains('outages_user_id_status_index', $indexes);
        $this->assertContains('outages_user_id_created_at_index', $indexes);

        $constraints = collect(DB::select("select conname from pg_constraint where conrelid = 'outages'::regclass"))
            ->pluck('conname');

        $this->assertContains('outages_radius_m_check', $constraints);
        $this->assertContains('outages_duration_type_check', $constraints);
        $this->assertContains('outages_status_check', $constraints);
        $this->assertContains('outages_expires_at_check', $constraints);
    }

    public function test_migration_is_reversible(): void
    {
        $migration = require database_path('migrations/2026_12_21_000001_create_outages_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('outages'));

        $migration->up();
        $this->assertTrue(Schema::hasTable('outages'));
    }
}
