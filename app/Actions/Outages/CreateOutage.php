<?php

declare(strict_types=1);

namespace App\Actions\Outages;

use App\Data\OutageData;
use App\Enums\OutageStatus;
use App\Exceptions\Outages\OutageLimitsMisconfigured;
use App\Exceptions\Outages\TooManyActiveOutages;
use App\Exceptions\Outages\TooManyOutages;
use App\Models\Outage;
use App\Models\User;
use App\Support\OutageMapCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;

/**
 * Creates an outage from an already validated payload (D95, D97).
 */
final class CreateOutage
{
    public function handle(User $user, OutageData $data): Outage
    {
        $maxPerHour = (int) config('outages.max_per_hour');
        $maxActive = (int) config('outages.max_active');

        $outage = DB::transaction(function () use ($user, $data, $maxPerHour, $maxActive): Outage {
            // Serialize submissions per user: the second request must see the
            // first one's attempts and rows (D12, D129, REQ-11).
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $key = "outages:create:{$locked->id}";

            // D133: an invalid configuration fails closed. The guards are
            // explicit on purpose: they must not depend on how the limiter
            // treats a maximum of zero (the first attempt passes) or on the
            // count comparison. The user gets a neutral message; the real
            // numbers go to the operator log. D134: it is a permanent error,
            // so it is a 503 without Retry-After, never "wait one hour".
            if ($maxPerHour < 1) {
                Log::error('Invalid outages.max_per_hour configuration; rejecting creation.', [
                    'max_per_hour' => $maxPerHour,
                ]);

                throw new OutageLimitsMisconfigured;
            }

            if ($maxActive < 1) {
                Log::error('Invalid outages.max_active configuration; rejecting creation.', [
                    'max_active' => $maxActive,
                ]);

                throw new OutageLimitsMisconfigured;
            }

            if (RateLimiter::tooManyAttempts($key, $maxPerHour)) {
                // availableIn() can be 0 at the window edge: Retry-After: 0
                // would say "retry now" while the limiter still blocks.
                throw new TooManyOutages(retryAfter: max(1, RateLimiter::availableIn($key)));
            }

            // D110: there is no User::outages(); count through the model and
            // the active() scope, never status alone (REQ-09). The lock above
            // serializes the count with the insert (REQ-11).
            if (Outage::where('user_id', $locked->id)->active()->count() >= $maxActive) {
                throw new TooManyActiveOutages;
            }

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

            // Return a usable model: lat/lng only exist with the coordinate
            // aliases, and the caller (M09) should not have to re-query.
            $created = Outage::withCoordinates()->findOrFail($outage->id);

            // Only a successful creation consumes quota (D26, REQ-05), and the
            // hit stays inside the lock so a concurrent request sees it (D129).
            RateLimiter::hit($key, 3600);

            return $created;
        });

        // After the commit, never inside: inside the transaction the
        // pre-commit state would be cached.
        $this->invalidateMap();

        return $outage;
    }

    /**
     * A cache failure must not turn a committed write into a 500: the
     * staleness is bounded by the short TTL.
     */
    private function invalidateMap(): void
    {
        try {
            OutageMapCache::flush();
        } catch (Throwable $e) {
            report($e);
        }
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
