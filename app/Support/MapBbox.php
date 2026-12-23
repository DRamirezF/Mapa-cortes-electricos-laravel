<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * Geographic rectangle of the public map, in PostGIS order
 * (minLng, minLat, maxLng, maxLat), never [lat, lng].
 */
final readonly class MapBbox
{
    public function __construct(
        public float $minLng,
        public float $minLat,
        public float $maxLng,
        public float $maxLat,
    ) {}

    /**
     * PostGIS order: minLng,minLat,maxLng,maxLat.
     * Assumes the text was already validated by the request (regex).
     */
    public static function fromString(string $value): self
    {
        $parts = explode(',', $value);

        if (count($parts) !== 4) {
            throw new InvalidArgumentException("El bbox debe tener cuatro números: «{$value}».");
        }

        [$minLng, $minLat, $maxLng, $maxLat] = array_map(
            static fn (string $part): float => (float) $part,
            $parts,
        );

        return new self($minLng, $minLat, $maxLng, $maxLat);
    }

    public function isOrdered(): bool
    {
        return $this->minLng < $this->maxLng && $this->minLat < $this->maxLat;
    }

    public function isInRange(): bool
    {
        return $this->minLat >= -90.0 && $this->maxLat <= 90.0
            && $this->minLng >= -180.0 && $this->maxLng <= 180.0;
    }

    public function area(): float
    {
        return ($this->maxLng - $this->minLng) * ($this->maxLat - $this->minLat);
    }

    public function maxSpan(): float
    {
        return max($this->maxLng - $this->minLng, $this->maxLat - $this->minLat);
    }

    public function isWithinArea(float $maxArea, float $maxSpan): bool
    {
        return $this->area() <= $maxArea && $this->maxSpan() <= $maxSpan;
    }
}
