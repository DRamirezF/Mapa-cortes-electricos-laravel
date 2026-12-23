<?php

declare(strict_types=1);

namespace App\Actions\Outages;

use App\Enums\OutageStatus;
use App\Models\Outage;
use App\Models\User;
use App\Support\OutageMapCache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Closes an outage ("La electricidad ha vuelto"). Idempotent: closing an
 * already closed outage returns it untouched (D94, D108, D112).
 */
final class CloseOutage
{
    public function handle(User $user, Outage $outage): Outage
    {
        $closed = DB::transaction(function () use ($user, $outage): Outage {
            Gate::forUser($user)->authorize('close', $outage);

            // The row is locked and checked again: it may have expired
            // between the form and the save (T15, D112).
            $locked = Outage::query()->whereKey($outage->id)->lockForUpdate()->firstOrFail();

            Gate::forUser($user)->authorize('close', $locked);

            // Idempotent: a second close must not move closed_at.
            if ($locked->status !== OutageStatus::Closed) {
                // Only status and closed_at change: expires_at and location
                // are left as they were.
                $locked->status = OutageStatus::Closed;
                $locked->closed_at = now()->toImmutable();
                $locked->save();
            }

            return Outage::withCoordinates()->findOrFail($locked->id);
        });

        // After the commit, never inside.
        $this->invalidateMap();

        return $closed;
    }

    /**
     * A cache failure must not turn a committed write into a 500.
     */
    private function invalidateMap(): void
    {
        try {
            OutageMapCache::flush();
        } catch (Throwable $e) {
            report($e);
        }
    }
}
