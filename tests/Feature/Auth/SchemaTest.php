<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

// No RefreshDatabase on purpose: the database is checked before anything can drop tables.
class SchemaTest extends TestCase
{
    public function test_database_is_testing_postgres_with_expected_tables(): void
    {
        $this->assertSame('testing', DB::connection()->getDatabaseName());
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $this->artisan('migrate:fresh')->run();

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertFalse(Schema::hasTable('password_reset_tokens'));
    }
}
