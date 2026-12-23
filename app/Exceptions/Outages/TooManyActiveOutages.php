<?php

declare(strict_types=1);

namespace App\Exceptions\Outages;

/**
 * Maximum of active outages reached (REQ-10, D128).
 */
final class TooManyActiveOutages extends OutageLimitExceeded
{
    public function __construct()
    {
        parent::__construct($this->userMessage());
    }

    public function userMessage(): string
    {
        $limit = (int) config('outages.max_active');

        // D133: never tell the user "you have 0 active outages".
        if ($limit < 1) {
            return self::INVALID_CONFIG_MESSAGE;
        }

        $outages = $limit === 1 ? 'active outage' : 'active outages';

        return "You already have {$limit} {$outages}. Close one before creating another.";
    }

    public function status(): int
    {
        return 422;
    }
}
