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
     * Neutral Spanish messages (no voseo) shared by every consumer.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'lat.required' => 'La latitud es obligatoria.',
            'lat.numeric' => 'La latitud debe ser un número.',
            'lat.between' => 'La latitud debe estar entre -90 y 90.',
            'lng.required' => 'La longitud es obligatoria.',
            'lng.numeric' => 'La longitud debe ser un número.',
            'lng.between' => 'La longitud debe estar entre -180 y 180.',
            'radius_km.required' => 'El radio es obligatorio.',
            'radius_km.numeric' => 'El radio debe ser un número.',
            'radius_km.between' => 'El radio debe estar entre 0,5 y 25 km.',
            'duration_type.required' => 'Elige un tipo de duración.',
            'duration_type.enum' => 'Elige un tipo de duración válido.',
            'hours.integer' => 'La duración en horas debe ser un número entero.',
            'hours.between' => 'La duración debe estar entre 1 y 72 horas.',
            'hours.required_if' => 'Indica cuántas horas dura el corte.',
            'description.string' => 'La descripción debe ser texto.',
            'description.max' => 'La descripción no puede superar los 500 caracteres.',
        ];
    }

    public static function isValidRadiusKm(float $radiusKm): bool
    {
        return $radiusKm >= self::MIN_RADIUS_KM && $radiusKm <= self::MAX_RADIUS_KM;
    }
}
