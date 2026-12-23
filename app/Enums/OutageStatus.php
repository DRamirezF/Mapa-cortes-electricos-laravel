<?php

declare(strict_types=1);

namespace App\Enums;

enum OutageStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Expired => 'Expired',
            self::Closed => 'Closed',
        };
    }

    public function isFinal(): bool
    {
        return $this !== self::Active;
    }
}
