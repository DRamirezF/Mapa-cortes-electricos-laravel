<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Outage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Whitelist of the public map (L146, L172, D08).
 *
 * Whatever is not here does not leave, even if the model has it loaded:
 * user_id, location, status, closed_at, updated_at, the user relation, name,
 * email. The query projection does not select them either (double barrier).
 *
 * @mixin Outage
 */
final class OutageMapResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Outage $outage */
        $outage = $this->resource;

        return [
            'id' => $outage->id,                                     // public ULID (D21)
            'lat' => (float) $outage->lat,                            // accessor D105
            'lng' => (float) $outage->lng,
            'radius_m' => (int) $outage->radius_m,                    // meters (D28)
            'started_at' => $outage->created_at->toIso8601ZuluString(), // D13
            'expires_at' => $outage->expires_at->toIso8601ZuluString(),
            'duration_type' => $outage->duration_type->value,         // fixed | until_closed
            'description' => $outage->description,                   // raw, nullable
        ];
    }
}
