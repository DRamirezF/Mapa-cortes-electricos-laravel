<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->geography('location', subtype: 'point', srid: 4326);
            $table->unsignedInteger('radius_m');
            $table->string('duration_type', 20);
            $table->string('status', 20)->default('active');
            $table->string('description', 500)->nullable();
            $table->timestampTz('expires_at');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->spatialIndex('location', 'outages_location_gist');
            $table->index(['status', 'expires_at']);
            $table->index(['user_id', 'status']);
            $table->index(['user_id', 'created_at']);
        });

        // Defense in depth: the messages live in PHP (OutageRules), these stop
        // corrupt rows written by raw SQL or a future bug.
        DB::statement('ALTER TABLE outages ADD CONSTRAINT outages_radius_m_check CHECK (radius_m BETWEEN 500 AND 25000)');
        DB::statement("ALTER TABLE outages ADD CONSTRAINT outages_duration_type_check CHECK (duration_type IN ('fixed', 'until_closed'))");
        DB::statement("ALTER TABLE outages ADD CONSTRAINT outages_status_check CHECK (status IN ('active', 'expired', 'closed'))");
        DB::statement("ALTER TABLE outages ADD CONSTRAINT outages_expires_at_check CHECK (expires_at > created_at AND expires_at <= created_at + interval '72 hours')");
    }

    public function down(): void
    {
        Schema::dropIfExists('outages');
    }
};
