<?php

declare(strict_types=1);

namespace App\Enums;

enum DurationType: string
{
    case Fixed = 'fixed';
    case UntilClosed = 'until_closed';

    public function label(): string
    {
        return match ($this) {
            self::Fixed => 'Fixed duration',
            self::UntilClosed => 'Until I close it',
        };
    }

    public function hasFixedHours(): bool
    {
        return $this === self::Fixed;
    }
}
