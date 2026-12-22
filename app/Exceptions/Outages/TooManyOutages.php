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

        $reports = $limit === 1 ? 'reporte' : 'reportes';
        $minutes = (int) ceil($this->retryAfter / 60);
        $wait = $minutes === 1 ? '1 minuto' : "{$minutes} minutos";

        return "Llegaste al límite de {$limit} {$reports} por hora. Puedes volver a reportar en {$wait}.";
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
