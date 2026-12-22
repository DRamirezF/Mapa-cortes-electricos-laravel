<?php

declare(strict_types=1);

namespace App\Actions\Outages;

use App\Data\OutageData;
use App\Enums\OutageStatus;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates an outage from an already validated payload (D95, D97).
 */
final class CreateOutage
{
    public function handle(User $user, OutageData $data): Outage
    {
        return DB::transaction(function () use ($user, $data): Outage {
            $now = now()->toImmutable();

            $outage = new Outage([
                'description' => $data->description,
                'radius_m' => $data->radiusMeters(),
                'duration_type' => $data->durationType,
            ]);

            // Server-owned fields: the client never sets them (REQ-12, S05).
            // Filling created_at explicitly makes the 72-hour ceiling measure
            // from the stored start time (design 6.2).
            $outage->user_id = $user->id;
            $outage->status = OutageStatus::Active;
            $outage->created_at = $now;
            $outage->expires_at = $data->expiresAt($now);

            // location is NOT NULL, so the INSERT needs a value. This constant
            // is overwritten by storeLocation() inside the same transaction;
            // the real coordinates only ever travel as bindings.
            $outage->location = DB::raw('ST_SetSRID(ST_MakePoint(0, 0), 4326)::geography');

            $outage->save();

            $this->storeLocation($outage, $data->lat, $data->lng);

            // Drop the placeholder from memory: a later save() on this instance
            // must not write it back over the real point.
            unset($outage->location);

            // M04 hook: per-user rate limits and active-outage caps belong
            // here, inside the same transaction (D109).

            // Return a usable model: lat/lng only exist with the coordinate
            // aliases, and the caller (M09) should not have to re-query.
            return Outage::withCoordinates()->findOrFail($outage->id);
        });
    }

    /**
     * geography has no typed query-builder support, so the write is isolated
     * here. ST_MakePoint takes (lng, lat) and without an explicit SRID the
     * cast to geography is fragile (T19). Bindings only: the coordinate is
     * never interpolated into the SQL (S10).
     */
    private function storeLocation(Outage $outage, float $lat, float $lng): void
    {
        DB::update(
            'UPDATE outages SET location = ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography WHERE id = ?',
            [$lng, $lat, $outage->id],
        );
    }
}
