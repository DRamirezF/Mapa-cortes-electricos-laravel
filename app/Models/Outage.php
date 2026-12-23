<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DurationType;
use App\Enums\OutageStatus;
use App\Support\MapBbox;
use App\Support\OutageRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * @property string $id
 * @property int $user_id
 * @property int $radius_m
 * @property DurationType $duration_type
 * @property OutageStatus $status
 * @property string|null $description
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read float $lat
 * @property-read float $lng
 */
class Outage extends Model
{
    use HasFactory, HasUlids;

    /**
     * Neither the EWKB of the geography column nor the owner's id may reach a
     * JSON payload. Hiding user_id does not affect the Policy: it reads the
     * attribute, not the serialized array.
     *
     * @var list<string>
     */
    protected $hidden = ['location', 'user_id'];

    /**
     * user_id, status, expires_at, closed_at and location are set by the
     * Actions, never mass-assigned from a request (S05).
     *
     * @var list<string>
     */
    protected $fillable = ['description', 'radius_m', 'duration_type'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'duration_type' => DurationType::class,
            'status' => OutageStatus::class,
            'expires_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            // Immutable timestamps too: the Actions do date arithmetic on
            // created_at (72-hour ceiling) and a mutable Carbon would be
            // changed in place.
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * "Active" is defined by the query, not by the persisted status: an
     * outage whose scheduler run is late is still excluded (D04, T12).
     */
    public function scopeActive(Builder $query): void
    {
        $this->applyActive($query);
    }

    /**
     * Complement of scopeActive() over rows with status Active: a row is due
     * when it is Active and expires_at is not in the future (<= now).
     */
    public function scopeDue(Builder $query): void
    {
        $this->applyDue($query);
    }

    /**
     * Active outages whose circle covers the given point (D05, T17).
     *
     * ST_MakePoint takes (lng, lat) and needs an explicit SRID before the
     * cast to geography (T19).
     *
     * Double filter, same idea as ADR 02: the constant maximum radius lets
     * the GiST index prefilter by bounding box; the per-row radius is the
     * exact check. With only the per-row predicate the planner cannot use
     * the index at all (verified with EXPLAIN on 100k rows).
     */
    public function scopeCovering(Builder $query, float $lat, float $lng): void
    {
        $this->applyActive($query);

        $query->whereRaw(
            'ST_DWithin(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)
                AND ST_DWithin(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, radius_m)',
            [$lng, $lat, OutageRules::MAX_RADIUS_M, $lng, $lat],
        );
    }

    /**
     * Explicit projection with the coordinates as aliases (D105, SQL-01).
     * It is meant to be the projection of the query; a narrower one (the
     * public map) can select its own columns plus the same aliases.
     */
    public function scopeWithCoordinates(Builder $query): void
    {
        $query->select([
            'outages.id',
            'outages.user_id',
            'outages.location',
            'outages.radius_m',
            'outages.duration_type',
            'outages.status',
            'outages.description',
            'outages.expires_at',
            'outages.closed_at',
            'outages.created_at',
            'outages.updated_at',
            DB::raw('ST_Y(outages.location::geometry) as lat'),
            DB::raw('ST_X(outages.location::geometry) as lng'),
        ]);
    }

    /**
     * Circles whose circle intersects the bbox (L147, D114).
     *
     * Same double filter as scopeCovering: the constant maximum radius lets
     * the GiST index prefilter by bounding box; the per-row radius is the
     * exact check. With only the per-row predicate the planner cannot use the
     * index at all.
     *
     * ST_MakeEnvelope takes (xmin, ymin, xmax, ymax), i.e.
     * (minLng, minLat, maxLng, maxLat). Bindings only: the bbox never enters
     * the SQL as text, so no value from the request is interpolated (S10).
     *
     * Geometry only: the endpoint composes ->active(), so the D04 filter
     * stays visible at the call site (scopeCovering, on the other hand,
     * already applies it inside).
     */
    public function scopeWithinBbox(Builder $query, MapBbox $bbox): void
    {
        // Code constant, never user data: the numbers travel as bindings.
        $envelope = 'ST_MakeEnvelope(?, ?, ?, ?, 4326)::geography';
        $coords = [$bbox->minLng, $bbox->minLat, $bbox->maxLng, $bbox->maxLat];

        $query->whereRaw(
            "ST_DWithin(location, {$envelope}, ?)
                AND ST_DWithin(location, {$envelope}, radius_m)",
            [...$coords, OutageRules::MAX_RADIUS_M, ...$coords],
        );
    }

    public function isActive(): bool
    {
        return $this->status === OutageStatus::Active && $this->expires_at->isFuture();
    }

    /**
     * Persisted Active but already due: the scheduler has not caught up yet.
     * Defined as Active && ! isActive() and not as expires_at->isPast():
     * isPast() is strict, so at the exact instant it would say "not due"
     * while active() already excludes the row (Carbon 3 semantics).
     */
    public function isDue(): bool
    {
        return $this->status === OutageStatus::Active && ! $this->isActive();
    }

    /**
     * The state the UI must show: a due outage is presented as Expired even
     * before the job persists it (D04, T12). Invariant:
     * effectiveStatus() === OutageStatus::Active <=> isActive().
     */
    public function effectiveStatus(): OutageStatus
    {
        return $this->isDue() ? OutageStatus::Expired : $this->status;
    }

    protected function lat(): Attribute
    {
        return Attribute::get(fn (): float => $this->coordinate('lat'));
    }

    protected function lng(): Attribute
    {
        return Attribute::get(fn (): float => $this->coordinate('lng'));
    }

    /**
     * Fail loud instead of returning null when the query did not select the
     * coordinate aliases: a silent null would reach the map as a missing pin.
     */
    private function coordinate(string $name): float
    {
        if (! array_key_exists($name, $this->attributes)) {
            throw new LogicException('Las coordenadas se leen con Outage::withCoordinates().');
        }

        return (float) $this->attributes[$name];
    }

    /**
     * Shared by scopeActive and scopeCovering so the definition of "active"
     * lives in one place (D04).
     */
    private function applyActive(Builder $query): void
    {
        $query->where('status', OutageStatus::Active)
            ->where('expires_at', '>', now());
    }

    /**
     * Complement of applyActive() over rows with status Active:
     * expires_at <= now() <=> NOT (expires_at > now()).
     */
    private function applyDue(Builder $query): void
    {
        $query->where('status', OutageStatus::Active)
            ->where('expires_at', '<=', now());
    }
}
