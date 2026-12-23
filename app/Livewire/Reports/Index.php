<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Actions\Outages\CloseOutage;
use App\Livewire\Concerns\MapsActionErrors;
use App\Models\Outage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app', ['title' => 'Mis reportes'])]
final class Index extends Component
{
    use MapsActionErrors;
    use WithPagination;

    /**
     * The owner's reports, newest first, 10 per page (D110, D155). The
     * projection with coordinates keeps the map-ready shape (D105/D121) and
     * the id tie-break makes the page stable when rows share created_at.
     */
    #[Computed]
    public function outages(): LengthAwarePaginator
    {
        return Outage::query()
            ->where('user_id', $this->actor()->id)
            ->withCoordinates()
            ->latest('created_at')
            ->orderByDesc('outages.id')
            ->paginate(10);
    }

    /**
     * findOrFail without an owner filter is deliberate: a foreign report is
     * a 403 from the Policy inside CloseOutage, never a 404 (D154). Only the
     * owner's expired report gets a friendly message.
     */
    public function close(string $outageId, CloseOutage $action): void
    {
        $outage = Outage::query()->findOrFail($outageId);

        try {
            $action->handle($this->actor(), $outage);
        } catch (AuthorizationException $exception) {
            if ($outage->user_id === $this->actor()->id) {
                $this->addError('close', 'Este corte ya venció: no se puede cerrar.');

                return;
            }

            throw $exception;
        }

        // Invalidates the #[Computed] so the re-render shows the closed row.
        unset($this->outages);
        session()->flash('status', 'La electricidad ha vuelto.');
    }

    public function render(): View
    {
        return view('livewire.reports.index');
    }
}
