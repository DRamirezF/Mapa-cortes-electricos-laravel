<?php

declare(strict_types=1);

namespace App\Actions\Outages;

use App\Enums\OutageStatus;
use App\Models\Outage;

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
        return Outage::query()
            ->where('status', OutageStatus::Active)
            ->where('expires_at', '<=', now())
            ->update(['status' => OutageStatus::Expired]);
    }
}
