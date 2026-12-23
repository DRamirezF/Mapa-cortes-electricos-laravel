<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\OutageMapRequest;
use App\Http\Resources\OutageMapResource;
use App\Models\Outage;
use App\Support\MapBbox;
use App\Support\OutageMapCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Public map of outages (L146, D08, M06-D1, M06-D3, M06-D4).
 *
 * Orchestrates the versioned cache, the whitelisted query, the hard row cap,
 * the truncation flag and the headers. The cached value is an array of
 * scalars (never models), and items are re-filtered by expires_at before
 * being served: the cache cell is rounded OUTWARD and lives for the TTL, so
 * an outage can expire while its item is still cached.
 */
final class OutageController extends Controller
{
    /**
     * Hard cap even if the configuration says otherwise (M06-D1): the env
     * can never make the endpoint return more than this.
     */
    private const HARD_MAX_RESULTS = 1000;

    public function __invoke(OutageMapRequest $request): JsonResponse
    {
        $payload = OutageMapCache::remember($request->bbox(), function (MapBbox $cell): array {
            $limit = $this->limit();
            $rows = $this->query($cell)->limit($limit + 1)->get();

            // limit + 1 is the exact truncation probe (M06-D1): one extra row
            // means there was more, and it is dropped before serializing so
            // the body never changes.
            return [
                'items' => OutageMapResource::collection($rows->take($limit))->resolve(),
                'truncated' => $rows->count() > $limit,
            ];
        });

        $headers = [
            // Only on the 200: this method never produces another status.
            'Cache-Control' => sprintf('public, max-age=%d', max(1, (int) config('map.cache_ttl', 10))),
        ];

        if ($payload['truncated']) {
            $headers['X-Result-Truncated'] = '1';
        }

        return response()->json(['data' => $this->notExpired($payload['items'])], 200, $headers);
    }

    /**
     * Whitelisted projection with the coordinates as aliases (D105, SQL-01).
     * The bbox enters only as bindings (S10), never interpolated as text.
     */
    private function query(MapBbox $cell): Builder
    {
        return Outage::query()
            ->active()          // status = active AND expires_at > now (D04)
            ->withinBbox($cell) // GiST prefilter + exact per-row radius (D114)
            ->select([
                'outages.id',
                'outages.radius_m',
                'outages.duration_type',
                'outages.description',
                'outages.expires_at',
                'outages.created_at',
                DB::raw('ST_Y(outages.location::geometry) as lat'),
                DB::raw('ST_X(outages.location::geometry) as lng'),
            ])
            ->orderByDesc('outages.created_at')
            ->orderByDesc('outages.id'); // stable tiebreak: sortable ULID (M06-D3)
    }

    /**
     * Fail closed: without a valid configuration nothing is returned.
     */
    private function limit(): int
    {
        return max(0, min((int) config('map.max_results', 0), self::HARD_MAX_RESULTS));
    }

    /**
     * Drop cached items whose expires_at is no longer in the future: an
     * expired outage must never be shown as active just because it is still
     * in the cache (D-M05-I). Order and list indexes are preserved.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function notExpired(array $items): array
    {
        return array_values(array_filter(
            $items,
            static fn (array $item): bool => CarbonImmutable::parse($item['expires_at'])->isFuture(),
        ));
    }
}
