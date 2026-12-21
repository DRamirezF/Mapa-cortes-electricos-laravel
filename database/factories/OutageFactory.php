<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DurationType;
use App\Enums\OutageStatus;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @extends Factory<Outage>
 */
class OutageFactory extends Factory
{
    protected $model = Outage::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'radius_m' => 1000,
            'duration_type' => DurationType::Fixed,
            'status' => OutageStatus::Active,
            'description' => null,
            'expires_at' => now()->addHours(6),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * lat/lng are accessors, not columns: translate them to the geography
     * column before the insert (D107). forceFill bypasses the minimal
     * $fillable on purpose: a factory is trusted test code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function newModel(array $attributes = []): Outage
    {
        $lat = (float) ($attributes['lat'] ?? -34.6037);
        $lng = (float) ($attributes['lng'] ?? -58.3816);
        unset($attributes['lat'], $attributes['lng']);

        $outage = parent::newModel();
        $outage->forceFill([
            ...$attributes,
            'location' => DB::raw(sprintf(
                'ST_SetSRID(ST_MakePoint(%.8F, %.8F), 4326)::geography',
                $lng,
                $lat,
            )),
        ]);

        return $outage;
    }

    public function active(): static
    {
        return $this->state(fn (): array => [
            'status' => OutageStatus::Active,
            'expires_at' => now()->addHours(6),
        ]);
    }

    /**
     * A due but not yet persisted outage: status stays active on purpose so
     * the "read by date" rule can be tested (REQ-13). created_at moves back
     * so the 72-hour CHECK still holds.
     */
    public function expired(): static
    {
        return $this->state(fn (): array => [
            'status' => OutageStatus::Active,
            'created_at' => now()->subHours(2),
            'expires_at' => now()->subHour(),
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => [
            'status' => OutageStatus::Closed,
            'closed_at' => now(),
        ]);
    }

    public function untilClosed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'duration_type' => DurationType::UntilClosed,
            'expires_at' => Carbon::parse($attributes['created_at'])->addHours(72),
        ]);
    }

    public function covering(float $lat, float $lng, int $radiusM = 5000): static
    {
        return $this->state(fn (): array => [
            'lat' => $lat,
            'lng' => $lng,
            'radius_m' => $radiusM,
        ]);
    }
}
