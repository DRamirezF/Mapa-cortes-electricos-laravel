<?php

declare(strict_types=1);

namespace App\Exceptions\Outages;

use RuntimeException;

/**
 * Base for the abuse-prevention limits of outage creation (D127).
 *
 * UI code (M09) catches this single type and shows userMessage() inline,
 * so a new limit does not require touching the component.
 */
abstract class OutageLimitExceeded extends RuntimeException
{
    abstract public function userMessage(): string;

    abstract public function status(): int;

    public function retryAfterSeconds(): ?int
    {
        return null;
    }
}
