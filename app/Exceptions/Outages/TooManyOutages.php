<?php

declare(strict_types=1);

namespace App\Exceptions\Outages;

/**
 * Hourly creation limit reached (REQ-07, D128).
 */
final class TooManyOutages extends OutageLimitExceeded
{
    public function __construct(private readonly int $retryAfter)
    {
        parent::__construct($this->userMessage());
    }

    public function userMessage(): string
    {
        $limit = (int) config('outages.max_per_hour');

        // D133: with an invalid limit say nothing about a "limit of 0".
        if ($limit < 1) {
            return self::INVALID_CONFIG_MESSAGE;
        }

        $outages = $limit === 1 ? 'outage' : 'outages';
        $minutes = (int) ceil($this->retryAfter / 60);
        $wait = $minutes === 1 ? '1 minute' : "{$minutes} minutes";

        return "You've reached the limit of {$limit} {$outages} per hour. You can report again in {$wait}.";
    }

    public function status(): int
    {
        return 429;
    }

    public function retryAfterSeconds(): int
    {
        return $this->retryAfter;
    }
}
