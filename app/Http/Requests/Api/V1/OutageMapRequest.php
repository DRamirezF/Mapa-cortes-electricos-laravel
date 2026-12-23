<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Support\MapBbox;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;
use LogicException;

/**
 * Validates the public map bbox (L147, L173).
 *
 * Defense chain (S10): regex (text) → parse to floats → order → range →
 * area/span. The validated floats reach the query as bindings; the raw text
 * is never interpolated into SQL.
 */
final class OutageMapRequest extends FormRequest
{
    private ?MapBbox $bbox = null;

    /**
     * Public read-only endpoint: there is no user to authorize.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'bbox' => [
                'required',
                'string',
                'max:80',
                // PostGIS order: minLng,minLat,maxLng,maxLat. 1-3 integers in
                // EVERY position (180 is a valid longitude; the exact range is
                // decided by MapBbox::isInRange). No spaces or exponent.
                // The D modifier anchors $ at the very end, so a trailing
                // newline is rejected instead of slipping through.
                'regex:/^-?\d{1,3}(?:\.\d+)?(?:,-?\d{1,3}(?:\.\d+)?){3}$/D',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bbox.required' => 'El parámetro bbox es obligatorio.',
            'bbox.string' => 'El bbox debe ser texto.',
            'bbox.max' => 'El bbox es demasiado largo.',
            'bbox.regex' => 'El bbox debe tener el formato minLng,minLat,maxLng,maxLat.',
        ];
    }

    /**
     * Extra validation over the already parsed numbers (L173, S09).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // The regex already failed: do not parse garbage.
                if ($validator->errors()->has('bbox')) {
                    return;
                }

                $bbox = MapBbox::fromString($this->string('bbox')->toString());

                if (! $bbox->isOrdered()) {
                    $validator->errors()->add('bbox', 'El bbox debe cumplir minLng < maxLng y minLat < maxLat.');

                    return;
                }

                if (! $bbox->isInRange()) {
                    $validator->errors()->add('bbox', 'El bbox está fuera de rango: latitud -90..90 y longitud -180..180.');

                    return;
                }

                $maxArea = (float) config('map.max_bbox_area', 0);
                $maxSpan = (float) config('map.max_bbox_span', 0);

                // Fail closed: without a valid configuration the bbox is rejected.
                if ($maxArea <= 0 || $maxSpan <= 0 || ! $bbox->isWithinArea($maxArea, $maxSpan)) {
                    $validator->errors()->add('bbox', 'El área visible es demasiado grande; acerca el mapa.');

                    return;
                }

                $this->bbox = $bbox;
            },
        ];
    }

    /**
     * The already validated bbox. It only exists after validation: using it
     * earlier is a bug, not an edge case.
     *
     * @throws LogicException
     */
    public function bbox(): MapBbox
    {
        if ($this->bbox === null) {
            throw new LogicException('bbox() solo está disponible con la solicitud validada.');
        }

        return $this->bbox;
    }
}
