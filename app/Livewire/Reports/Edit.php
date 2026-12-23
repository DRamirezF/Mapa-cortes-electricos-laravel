<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Livewire\Forms\OutageEditForm;
use App\Models\Outage;
use App\Support\OutageRules;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Edit page for one of the owner's active reports (P6: entry, authorization
 * and the initial load; the counter, saving and closing arrive in P7).
 */
#[Layout('components.layouts.app', ['title' => 'Editar reporte'])]
final class Edit extends Component
{
    /**
     * Only the owner's own id travels to the client, locked (REQ-09.1). The
     * model itself lives in a computed property, never in a public one.
     */
    #[Locked]
    public string $outageId;

    public OutageEditForm $form;

    public function mount(Outage $outage): void
    {
        // Entry authorization: a foreign or expired report is a 403, not a
        // 404 (D108, D154). UpdateOutage re-checks under lock when saving (T15).
        Gate::authorize('update', $outage);

        $this->outageId = $outage->id;
        $this->form = new OutageEditForm($this, 'form');
        $this->form->setOutage($outage);
    }

    /**
     * findOrFail without an owner filter is deliberate: a foreign report is
     * a 403 from the Policy inside UpdateOutage, never a 404 (D154).
     */
    #[Computed]
    public function outage(): Outage
    {
        return Outage::query()->findOrFail($this->outageId);
    }

    public function render(): View
    {
        return view('livewire.reports.edit', [
            'minRadius' => OutageRules::MIN_RADIUS_KM,
            'maxRadius' => OutageRules::MAX_RADIUS_KM,
            'maxHours' => OutageRules::MAX_HOURS,
            'maxDescription' => OutageRules::MAX_DESCRIPTION,
        ]);
    }
}
