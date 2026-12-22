<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Outages\ExpireOutage;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\UniqueFor;

/**
 * Persists the expiration of due outages (D04, D96).
 *
 * Reading already excludes a due outage even if this job never runs
 * (Outage::scopeActive); the job only catches the stored status up for
 * history and statistics. One bulk UPDATE, idempotent, parameterless (S05).
 *
 * Laravel 13 reads #[UniqueFor] (or a uniqueFor() method), never a
 * $uniqueFor property: a property is ignored and the lock would be eternal.
 */
#[UniqueFor(300)]
final class ExpireOutages implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /**
     * One attempt: the next scheduler run re-dispatches, so a retry inside
     * the same minute would only duplicate work.
     */
    public int $tries = 1;

    /**
     * Below the redis retry_after (90 s, config/queue.php): a hung job
     * cannot be processed twice.
     */
    public int $timeout = 30;

    public function handle(ExpireOutage $expire): void
    {
        $expire->handle();
    }
}
