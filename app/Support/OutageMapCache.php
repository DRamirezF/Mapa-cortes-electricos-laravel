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
 * the tests would not notice it. The exact payload shape is owned by the
 * controller, which also re-filters items by expires_at before serving them:
 * a cached stale item must never be shown as active.
 */
final class OutageMapCache
{
    private const VERSION_KEY = 'outages:map:version';

    /**
     * Grid resolution: hundredths of a degree (~1.1 km at the latitude of
     * Buenos Aires). Edges are computed as index / INDEX_SCALE, not
     * index * 0.01: 0.01 is not exact in binary (-5830 * 0.01 is
     * -58.300000000000004, below the -58.30 a client sends), while division
     * by 100 is correctly rounded and gives exactly the float of the decimal
     * grid line.
     */
    private const INDEX_SCALE = 100;

    /**
     * @param  Closure(MapBbox): array{items: list<array<string, mixed>>, truncated: bool}  $resolve
     * @return array{items: list<array<string, mixed>>, truncated: bool}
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
        return (int) round($value * self::INDEX_SCALE);
    }

    /**
     * Smallest grid edge that is <= the value.
     *
     * The starting index is the NEAREST one, not floor(): $value * INDEX_SCALE
     * is not exact in binary, so for a value exactly on a grid line the scaled
     * value can land one ulp BELOW the integer and floor() would round the
     * minimum UP, shrinking the cell (an outage on the edge could disappear,
     * REQ-24). From the nearest index one step against the real edge value is
     * exact: the edge compared is the same expression that is returned.
     */
    private static function lowerEdge(float $value): float
    {
        $index = (int) round($value * self::INDEX_SCALE);

        if ($index / self::INDEX_SCALE > $value) {
            $index--;
        }

        return $index / self::INDEX_SCALE;
    }

    /** Largest grid edge that is >= the value (same nearest-index correction as lowerEdge). */
    private static function upperEdge(float $value): float
    {
        $index = (int) round($value * self::INDEX_SCALE);

        if ($index / self::INDEX_SCALE < $value) {
            $index++;
        }

        return $index / self::INDEX_SCALE;
    }
}
