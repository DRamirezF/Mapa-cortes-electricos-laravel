<?php

declare(strict_types=1);

namespace App\Actions\Outages;

use App\Data\OutageUpdateData;
use App\Enums\DurationType;
use App\Models\Outage;
use App\Models\User;
use App\Support\OutageMapCache;
use App\Support\OutageRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Edits an outage's radius, duration and description from an already
 * validated payload (D24, D106, D112). Location is never edited (L136).
 */
final class UpdateOutage
{
    public function handle(User $user, Outage $outage, OutageUpdateData $data): Outage
    {
        $updated = DB::transaction(function () use ($user, $outage, $data): Outage {
            Gate::forUser($user)->authorize('update', $outage);

            // The row is locked and checked again: it may have expired
            // between the form and the save (T15, D112).
            $locked = Outage::query()->whereKey($outage->id)->lockForUpdate()->firstOrFail();

            Gate::forUser($user)->authorize('update', $locked);

            $now = now()->toImmutable();
            $ceiling = $locked->created_at->addHours(OutageRules::MAX_HOURS);

            $expiresAt = $this->resolveExpiry($locked, $data, $now, $ceiling);

            // Over the ceiling or already past is a validation error, not a
            // silent clamp (D106).
            if ($expiresAt->greaterThan($ceiling)) {
                throw ValidationException::withMessages([
                    'hours' => 'La duración no puede superar las 72 horas desde la creación.',
                ]);
            }

            if ($expiresAt->lessThanOrEqualTo($now)) {
                throw ValidationException::withMessages([
                    'hours' => 'La nueva duración debe quedar en el futuro.',
                ]);
            }

            $locked->radius_m = $data->radiusMeters();
            $locked->description = $data->description;
            $locked->duration_type = $data->durationType;
            $locked->expires_at = $expiresAt;
            $locked->save();

            // The caller needs the coordinates too (the alias is not in the
            // locked row).
            return Outage::withCoordinates()->findOrFail($locked->id);
        });

        // After the commit, never inside.
        $this->invalidateMap();

        return $updated;
    }

    /**
     * A cache failure must not turn a committed write into a 500.
     */
    private function invalidateMap(): void
    {
        try {
            OutageMapCache::flush();
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * The new expiry depends on the stored state, never on what the client
     * sends: expires_at is the source of truth (D24).
     */
    private function resolveExpiry(
        Outage $locked,
        OutageUpdateData $data,
        CarbonImmutable $now,
        CarbonImmutable $ceiling,
    ): CarbonImmutable {
        if ($data->durationType === DurationType::UntilClosed) {
            return $ceiling;
        }

        if ($data->hours === null) {
            throw ValidationException::withMessages([
                'hours' => OutageRules::messages()['hours.required_if'],
            ]);
        }

        if ($locked->duration_type === DurationType::UntilClosed) {
            return $now->addHours($data->hours);
        }

        // The signed delta is applied to the date read from the database.
        return $locked->expires_at->addHours($data->hours);
    }
}
