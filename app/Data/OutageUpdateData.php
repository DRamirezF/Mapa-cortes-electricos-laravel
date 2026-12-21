<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\DurationType;

/**
 * Validated payload for editing an outage (D106). hours keeps its sign: the
 * Action decides what it means from the current state (D24).
 */
final readonly class OutageUpdateData
{
    public function __construct(
        public DurationType $durationType,
        public ?int $hours,
        public float $radiusKm,
        public ?string $description,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     */
    public static function fromArray(array $validated): self
    {
        $durationType = $validated['duration_type'];

        return new self(
            durationType: $durationType instanceof DurationType ? $durationType : DurationType::from((string) $durationType),
            hours: isset($validated['hours']) ? (int) $validated['hours'] : null,
            radiusKm: (float) $validated['radius_km'],
            description: OutageData::normalizeDescription($validated['description'] ?? null),
        );
    }

    public function radiusMeters(): int
    {
        return OutageData::metersFromKilometers($this->radiusKm);
    }
}
