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
        $outages = $limit === 1 ? 'corte activo' : 'cortes activos';

        return "Ya tienes {$limit} {$outages}. Cierra uno antes de crear otro.";
    }

    public function status(): int
    {
        return 422;
    }
}
