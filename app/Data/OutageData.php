<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\DurationType;
use App\Support\OutageRules;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Validated payload for creating an outage (D95).
 */
final readonly class OutageData
{
    public function __construct(
        public float $lat,
        public float $lng,
        public float $radiusKm,
        public DurationType $durationType,
        public ?int $hours,
        public ?string $description,
    ) {}

    /**
     * Builds the DTO from a validated array, ignoring trust fields such as
     * user_id, status or expires_at (S05).
     *
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        return new self(
            lat: (float) $validated['lat'],
            lng: (float) $validated['lng'],
            radiusKm: (float) $validated['radius_km'],
            durationType: self::toDurationType($validated['duration_type']),
            hours: isset($validated['hours']) ? (int) $validated['hours'] : null,
            description: self::normalizeDescription($validated['description'] ?? null),
        );
    }

    public function radiusMeters(): int
    {
        return self::metersFromKilometers($this->radiusKm);
    }

    /**
     * The only kilometres-to-metres conversion in the codebase (D28).
     */
    public static function metersFromKilometers(float $km): int
    {
        return (int) round($km * 1000);
    }

    /**
     * Inverse of metersFromKilometers() for the edit form (D166, Q6):
     * stored metres become editable kilometres.
     */
    public static function kilometersFromMeters(int $meters): float
    {
        return $meters / 1000;
    }

    /**
     * Until-closed outages still get a 72-hour ceiling; fixed ones expire
     * after their hours.
     */
    public function expiresAt(CarbonImmutable $createdAt): CarbonImmutable
    {
        if ($this->durationType === DurationType::UntilClosed) {
            return $createdAt->addHours(OutageRules::MAX_HOURS);
        }

        if ($this->hours === null) {
            throw new InvalidArgumentException('A fixed outage needs hours to compute expires_at.');
        }

        return $createdAt->addHours($this->hours);
    }

    /**
     * An empty description is stored as null (D111). Shared with
     * OutageUpdateData so the rule lives in one place.
     */
    public static function normalizeDescription(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $trimmed = trim($description);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function toDurationType(mixed $value): DurationType
    {
        return $value instanceof DurationType ? $value : DurationType::from((string) $value);
    }
}
