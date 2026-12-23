<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Support\OutageRules;
use Livewire\Form;

/**
 * Creation form for a report (D153): snake_case properties mirroring
 * OutageRules so the validated array feeds OutageData::fromArray() directly.
 * There are no trust fields (user_id, status, expires_at) here.
 */
final class OutageForm extends Form
{
    public ?float $lat = null;

    public ?float $lng = null;

    public float $radius_km = 5.0;

    public string $duration_type = 'fixed';

    public ?int $hours = 24;

    public string $description = '';

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return OutageRules::rules();
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return OutageRules::messages();
    }
}
