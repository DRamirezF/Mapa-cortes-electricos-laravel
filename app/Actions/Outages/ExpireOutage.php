<?php

declare(strict_types=1);

namespace App\Actions\Outages;

use App\Enums\OutageStatus;
use App\Models\Outage;
use App\Support\OutageMapCache;
use Throwable;

/**
 * Marks every due active outage as expired and returns the affected rows.
 *
 * This is a bulk UPDATE on purpose (D6): it runs over the whole table, so it
 * does not fire model events or observers. The job and the scheduler that run
 * it live in M05 (D96).
 */
final class ExpireOutage
{
    public function handle(): int
    {
        // No transaction: it is a single statement.
        $affected = Outage::query()
            ->due()
            ->update(['status' => OutageStatus::Expired]);

        // Only when something changed: a no-op run must not throw the cache
        // away (the bulk UPDATE fires no model events either).
        if ($affected > 0) {
            $this->invalidateMap();
        }

        return $affected;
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
}
