<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Cache of the public map (D08, D32).
 *
 * The key uses the bbox rounded OUTWARD on a 0.01 deg grid (~1.1 km at the
 * latitude of Buenos Aires), so the cached cell always CONTAINS the visible
 * area: an outage on the edge never disappears from the map.
 *
 * The cached value is an array of SCALARS (the JSON produced by the Resource
 * plus the truncation flag) and never Eloquent models: config/cache.php sets
 * `serializable_classes` to false (Laravel 13), so a cached model would come
 * back as __PHP_Incomplete_Class from Redis, while the `array` store used by
 * the tests would not notice it. The exact payload shape is pending M05.
 */
final class OutageMapCache
{
    private const VERSION_KEY = 'outages:map:version';

    private const STEP = 0.01; // ~1.1 km at the latitude of Buenos Aires

    /**
     * value / STEP is not exact in binary floating point (-34.55 / 0.01 is
     * -3454.9999999999995). A quotient this close to an integer is on the grid
     * line: snapping keeps the cell boundaries exact on both sides.
     */
    private const SNAP = 1e-6;

    /**
     * Ulp guard for index * STEP: the product may land a hair inside the value
     * (-5830 * 0.01 is -58.300000000000004 for a value of -58.30). It is far
     * smaller than STEP, so index() still resolves the same cell.
     */
    private const EDGE_GUARD = self::STEP * 1e-9;

    /**
     * @param  Closure(MapBbox): array{json: string, truncated: bool}  $resolve
     * @return array{json: string, truncated: bool}
     */
    public static function remember(MapBbox $visible, Closure $resolve): array
    {
        // Query the ROUNDED cell, not the visible bbox: two bboxes of the same
        // cell share a key, and the value of the first one might not cover the
        // second if the visible bbox were queried (that breaks containment).
        $cell = self::rounded($visible);

        return Cache::remember(
            self::keyFor($cell),
            now()->addSeconds(max(1, (int) config('map.cache_ttl', 10))),
            static fn (): array => $resolve($cell),
        );
    }

    /**
     * Invalidate every live key by changing the version. Called AFTER the
     * outage transaction committed (inside it the pre-commit state would be
     * cached).
     */
    public static function flush(): void
    {
        Cache::put(self::VERSION_KEY, (string) Str::uuid(), now()->addDay());
    }

    public static function key(MapBbox $bbox): string
    {
        return self::keyFor(self::rounded($bbox));
    }

    /** Grid-aligned bbox that CONTAINS the original (it never shrinks it). */
    public static function rounded(MapBbox $bbox): MapBbox
    {
        return new MapBbox(
            self::lowerEdge($bbox->minLng),
            self::lowerEdge($bbox->minLat),
            self::upperEdge($bbox->maxLng),
            self::upperEdge($bbox->maxLat),
        );
    }

    private static function keyFor(MapBbox $cell): string
    {
        return sprintf(
            'outages:map:%s:%d,%d,%d,%d',
            (string) Cache::get(self::VERSION_KEY, '0'),
            self::index($cell->minLng),
            self::index($cell->minLat),
            self::index($cell->maxLng),
            self::index($cell->maxLat),
        );
    }

    /**
     * Integer index (hundredths of a degree): float formatting never changes
     * the key and -0.0 normalizes to 0.
     */
    private static function index(float $value): int
    {
        return (int) round($value / self::STEP);
    }

    /** Smallest grid edge that is <= the value. */
    private static function lowerEdge(float $value): float
    {
        $edge = self::lowerIndex($value) * self::STEP;

        return $edge > $value ? $edge - self::EDGE_GUARD : $edge;
    }

    /** Largest grid edge that is >= the value. */
    private static function upperEdge(float $value): float
    {
        $edge = self::upperIndex($value) * self::STEP;

        return $edge < $value ? $edge + self::EDGE_GUARD : $edge;
    }

    private static function lowerIndex(float $value): int
    {
        return (int) floor(self::snap($value / self::STEP));
    }

    private static function upperIndex(float $value): int
    {
        return (int) ceil(self::snap($value / self::STEP));
    }

    private static function snap(float $quotient): float
    {
        $nearest = round($quotient);

        return abs($quotient - $nearest) < self::SNAP ? $nearest : $quotient;
    }
}
