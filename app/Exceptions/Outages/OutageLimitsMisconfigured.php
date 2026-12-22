<?php

declare(strict_types=1);

namespace App\Exceptions\Outages;

/**
 * Invalid limit configuration (< 1): a permanent error, not a wait (D134).
 *
 * The user gets a neutral message and no Retry-After; the operator gets the
 * real numbers in the log.
 */
final class OutageLimitsMisconfigured extends OutageLimitExceeded
{
    public function __construct()
    {
        parent::__construct($this->userMessage());
    }

    public function userMessage(): string
    {
        return self::INVALID_CONFIG_MESSAGE;
    }

    public function status(): int
    {
        return 503;
    }
}
