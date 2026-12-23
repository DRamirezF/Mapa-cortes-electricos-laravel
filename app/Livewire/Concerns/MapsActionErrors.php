<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Shared by the report pages (D152, D154): resolves the acting user for
 * Livewire actions (the route's auth middleware does not protect them, T07)
 * and remaps the Action validation keys (hours) to the form object's fields
 * (form.hours), which is where the view reads them.
 */
trait MapsActionErrors
{
    private function actor(): User
    {
        return auth()->user() ?? abort(403);
    }

    private function addFormErrors(ValidationException $exception): void
    {
        foreach ($exception->errors() as $field => $messages) {
            foreach ($messages as $message) {
                $this->addError('form.'.$field, $message);
            }
        }
    }
}
