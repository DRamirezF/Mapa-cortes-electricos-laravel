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
    /**
     * Shown when the configured limit is invalid (< 1, D133): the real
     * numbers are for the operator log, not for the user.
     */
    protected const INVALID_CONFIG_MESSAGE = 'No se pueden crear reportes en este momento.';

    abstract public function userMessage(): string;

    abstract public function status(): int;

    public function retryAfterSeconds(): ?int
    {
        return null;
    }
}
