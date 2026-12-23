<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Actions\Outages\CreateOutage;
use App\Data\OutageData;
use App\Enums\DurationType;
use App\Exceptions\Outages\OutageLimitExceeded;
use App\Livewire\Concerns\MapsActionErrors;
use App\Livewire\Forms\OutageForm;
use App\Models\Outage;
use App\Support\OutageRules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('components.layouts.app', ['title' => 'Crear reporte'])]
final class Create extends Component
{
    use MapsActionErrors;

    public OutageForm $form;

    /**
     * Aggregate count only: no foreign model or personal data reaches the
     * client (T09).
     */
    public int $nearbyCount = 0;

    public function mount(): void
    {
        $this->form = new OutageForm($this, 'form');
    }

    /**
     * One request per gesture: the adapter emits map:point-selected once per
     * click or dragend, and Alpine forwards it here a single time.
     */
    public function setPoint(float $lat, float $lng): void
    {
        $this->form->lat = $lat;
        $this->form->lng = $lng;
        $this->nearbyCount = Outage::covering($lat, $lng)->count();
        $this->resetValidation(['form.lat', 'form.lng']);
    }

    /**
     * Documented exception to T20: the radius is always deferred, but the
     * duration type toggles the hours field, so it needs the live round trip.
     */
    public function updatedFormDurationType(string $value): void
    {
        if ($value === DurationType::UntilClosed->value) {
            $this->form->hours = null;

            return;
        }

        $this->form->hours ??= 24;
    }

    public function save(CreateOutage $action): void
    {
        $validated = $this->form->validate();

        try {
            $action->handle($this->actor(), OutageData::fromArray($validated));
        } catch (OutageLimitExceeded $exception) {
            // The single base type covers 429/422/503 (M04): never invent a
            // limit message, always use the exception's own (D127).
            $this->addError('limit', $exception->userMessage());

            return;
        } catch (ValidationException $exception) {
            $this->addFormErrors($exception);

            return;
        }

        session()->flash('status', 'Reporte creado.');
        $this->redirect(route('reports.index'));
    }

    public function render(): View
    {
        return view('livewire.reports.create', [
            'minRadius' => OutageRules::MIN_RADIUS_KM,
            'maxRadius' => OutageRules::MAX_RADIUS_KM,
            'minHours' => OutageRules::MIN_HOURS,
            'maxHours' => OutageRules::MAX_HOURS,
            'maxDescription' => OutageRules::MAX_DESCRIPTION,
        ]);
    }
}
