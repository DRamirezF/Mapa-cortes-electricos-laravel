<?php

declare(strict_types=1);

namespace App\Livewire\Forms;

use App\Data\OutageData;
use App\Models\Outage;
use App\Support\OutageRules;
use Livewire\Form;

/**
 * Edit form for a report (D153): the same rules as the update request plus an
 * initial load from the stored row. hours is a signed delta (D24), so it
 * starts at zero. There are no trust fields (user_id, status, expires_at).
 */
final class OutageEditForm extends Form
{
    public float $radius_km = 0.5;

    public string $duration_type = 'fixed';

    public ?int $hours = 0;

    public string $description = '';

    /**
     * Seeds the form from the model (REQ-07.4): stored metres become editable
     * kilometres through the single conversion in OutageData (D166, Q6).
     */
    public function setOutage(Outage $outage): void
    {
        $this->radius_km = OutageData::kilometersFromMeters($outage->radius_m);
        $this->duration_type = $outage->duration_type->value;
        $this->hours = 0;
        $this->description = (string) $outage->description;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return OutageRules::updateRules();
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        return OutageRules::messages();
    }
}
