<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Actions\Outages\CloseOutage;
use App\Actions\Outages\UpdateOutage;
use App\Data\OutageUpdateData;
use App\Enums\DurationType;
use App\Livewire\Concerns\MapsActionErrors;
use App\Livewire\Forms\OutageEditForm;
use App\Models\Outage;
use App\Support\OutageRules;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Edit page for one of the owner's active reports: entry and authorization,
 * the duration counter with its ceiling and floor, saving and closing.
 *
 * @property-read Outage $outage
 */
#[Layout('components.layouts.app', ['title' => 'Edit report'])]
final class Edit extends Component
{
    use MapsActionErrors;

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
     *
     * withCoordinates() is mandatory because the preview map reads lat/lng:
     * without it the accessors throw a LogicException (D105).
     */
    #[Computed]
    public function outage(): Outage
    {
        return Outage::query()->withCoordinates()->findOrFail($this->outageId);
    }

    /**
     * The expiry the form would produce, with the same meaning as
     * UpdateOutage::resolveExpiry() (D24): until_closed pins the 72-hour
     * ceiling, a delta from until_closed counts from now, and a delta from a
     * fixed duration is applied to the stored expiry (D151).
     */
    #[Computed]
    public function previewExpiresAt(): CarbonImmutable
    {
        $ceiling = $this->outage->created_at->addHours(OutageRules::MAX_HOURS);

        if ($this->form->duration_type === DurationType::UntilClosed->value) {
            return $ceiling;
        }

        $hours = (int) ($this->form->hours ?? 0);

        if ($this->outage->duration_type === DurationType::UntilClosed) {
            return now()->toImmutable()->addHours($hours);
        }

        return $this->outage->expires_at->addHours($hours);
    }

    /**
     * Whole hours left from now to the preview, clamped between one and the
     * 72-hour ceiling: the counter shows accumulated hours while the delta
     * underneath stays signed (D24, D151). The ceiling is counted from
     * created_at, never from now.
     */
    #[Computed]
    public function previewRemainingHours(): int
    {
        $ceiling = $this->outage->created_at->addHours(OutageRules::MAX_HOURS);
        $expiresAt = $this->previewExpiresAt()->min($ceiling);
        $seconds = $expiresAt->getTimestamp() - now()->toImmutable()->getTimestamp();

        return max(1, (int) ceil($seconds / 3600));
    }

    /**
     * Whether a button for this delta may be enabled: the preview has to stay
     * in the future and under the ceiling (REQ-04.4). The server rejects it
     * anyway (the preview is only a preview).
     */
    public function canAdd(int $delta): bool
    {
        $next = $this->previewExpiresAt()->addHours($delta);

        return $next->isFuture()
            && $next->lessThanOrEqualTo($this->outage->created_at->addHours(OutageRules::MAX_HOURS));
    }

    public function adjust(int $delta): void
    {
        // until_closed has no counter: the delta is dropped (D151).
        if ($this->form->duration_type !== DurationType::Fixed->value) {
            $this->form->hours = null;

            return;
        }

        $this->form->hours = ($this->form->hours ?? 0) + $delta;
        $this->resetValidation('form.hours');
    }

    public function resetHours(): void
    {
        $this->form->hours = 0;
        $this->resetValidation('form.hours');
    }

    public function update(UpdateOutage $action): void
    {
        $validated = $this->form->validate();

        try {
            $action->handle($this->actor(), $this->outage, OutageUpdateData::fromArray($validated));
        } catch (ValidationException $exception) {
            // The Action reports hours; the field is form.hours (D152).
            $this->addFormErrors($exception);

            return;
        } catch (AuthorizationException $exception) {
            // Only the owner's expired report gets a friendly message; a
            // foreign one keeps its 403 (D154).
            if ($this->outage->user_id === $this->actor()->id) {
                $this->addError('form.hours', 'This outage has already expired and cannot be edited.');

                return;
            }

            throw $exception;
        }

        // The saved delta is spent: the counter starts again from the stored
        // expiry and the next ± applies to the saved value, not the old one.
        $this->form->hours = 0;

        // Invalidates the #[Computed] so the page shows the saved values: the
        // report and both previews derived from it (expiry and remaining hours).
        unset($this->outage, $this->previewExpiresAt, $this->previewRemainingHours);
        session()->flash('status', 'Report updated.');
    }

    public function close(CloseOutage $action): void
    {
        try {
            $action->handle($this->actor(), $this->outage);
        } catch (AuthorizationException $exception) {
            if ($this->outage->user_id === $this->actor()->id) {
                $this->addError('close', 'This outage has already expired: it cannot be closed.');

                return;
            }

            throw $exception;
        }

        // The closed report is no longer editable: back to the listing (D160).
        session()->flash('status', 'Power is back.');
        $this->redirect(route('reports.index'));
    }

    public function render(): View
    {
        return view('livewire.reports.edit', [
            'minRadius' => OutageRules::MIN_RADIUS_KM,
            'maxRadius' => OutageRules::MAX_RADIUS_KM,
            'maxDescription' => OutageRules::MAX_DESCRIPTION,
        ]);
    }
}
