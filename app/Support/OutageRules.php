<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\DurationType;
use Illuminate\Validation\Rule;

/**
 * Single source for the outage validation rules (D11, D98): the Livewire form
 * object (M09) and the API form request (M06) both consume it.
 */
final class OutageRules
{
    public const MIN_RADIUS_KM = 0.5;

    public const MAX_RADIUS_KM = 25.0;

    /**
     * Derived, not duplicated: the spatial prefilter needs the maximum radius
     * in metres (a float, since constant expressions cannot cast).
     */
    public const MAX_RADIUS_M = self::MAX_RADIUS_KM * 1000;

    public const MIN_HOURS = 1;

    public const MAX_HOURS = 72;

    public const MAX_DESCRIPTION = 500;

    /**
     * Rules for creating an outage.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'radius_km' => ['required', 'numeric', sprintf('between:%s,%s', self::MIN_RADIUS_KM, self::MAX_RADIUS_KM)],
            'duration_type' => ['required', Rule::enum(DurationType::class)],
            'hours' => ['nullable', 'integer', sprintf('between:%d,%d', self::MIN_HOURS, self::MAX_HOURS), 'required_if:duration_type,fixed'],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION],
        ];
    }

    /**
     * Rules for editing an outage: no coordinates, and hours is a signed delta
     * bounded by the same 72-hour window (D24, D106). The floor and the
     * ceiling against the stored row are checked by the Action.
     *
     * @return array<string, array<int, mixed>>
     */
    public static function updateRules(): array
    {
        return [
            'radius_km' => ['required', 'numeric', sprintf('between:%s,%s', self::MIN_RADIUS_KM, self::MAX_RADIUS_KM)],
            'duration_type' => ['required', Rule::enum(DurationType::class)],
            'hours' => ['nullable', 'integer', sprintf('between:%d,%d', -self::MAX_HOURS, self::MAX_HOURS), 'required_if:duration_type,fixed'],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION],
        ];
    }

    /**
     * Neutral English messages (no voseo) shared by every consumer.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'lat.required' => 'Latitude is required.',
            'lat.numeric' => 'Latitude must be a number.',
            'lat.between' => 'Latitude must be between -90 and 90.',
            'lng.required' => 'Longitude is required.',
            'lng.numeric' => 'Longitude must be a number.',
            'lng.between' => 'Longitude must be between -180 and 180.',
            'radius_km.required' => 'Radius is required.',
            'radius_km.numeric' => 'Radius must be a number.',
            'radius_km.between' => 'The radius must be between 0.5 and 25 km.',
            'duration_type.required' => 'Choose a duration type.',
            'duration_type.enum' => 'Choose a valid duration type.',
            'hours.integer' => 'The duration in hours must be a whole number.',
            'hours.between' => 'The duration must be between 1 and 72 hours.',
            'hours.required_if' => 'Indicate how many hours the outage lasts.',
            'description.string' => 'The description must be a string.',
            'description.max' => 'The description cannot exceed 500 characters.',
        ];
    }

    public static function isValidRadiusKm(float $radiusKm): bool
    {
        return $radiusKm >= self::MIN_RADIUS_KM && $radiusKm <= self::MAX_RADIUS_KM;
    }
}
