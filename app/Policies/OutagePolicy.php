<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\OutageStatus;
use App\Models\Outage;
use App\Models\User;

/**
 * Discovered automatically from App\Models\Outage (no provider registration).
 * The rules are D108: the owner reads and edits only while active; closing is
 * idempotent, but an expired outage is never closed.
 */
final class OutagePolicy
{
    public function create(User $user): bool
    {
        return true;
    }

    public function view(User $user, Outage $outage): bool
    {
        return $this->owns($user, $outage);
    }

    public function update(User $user, Outage $outage): bool
    {
        return $this->owns($user, $outage) && $outage->isActive();
    }

    public function close(User $user, Outage $outage): bool
    {
        return $this->owns($user, $outage)
            && ($outage->isActive() || $outage->status === OutageStatus::Closed);
    }

    private function owns(User $user, Outage $outage): bool
    {
        return $outage->user_id === $user->id;
    }
}
