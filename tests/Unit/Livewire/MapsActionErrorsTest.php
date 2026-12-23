<?php

declare(strict_types=1);

namespace Tests\Unit\Livewire;

use App\Livewire\Concerns\MapsActionErrors;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class MapsActionErrorsTest extends TestCase
{
    public function test_add_form_errors_prefixes_action_keys_with_form(): void
    {
        $double = $this->double();

        $double->mapErrors(ValidationException::withMessages([
            'hours' => 'La duración no es válida.',
            'radius_km' => 'El radio no es válido.',
        ]));

        $errors = $double->getErrorBag();

        $this->assertSame(['La duración no es válida.'], $errors->get('form.hours'));
        $this->assertSame(['El radio no es válido.'], $errors->get('form.radius_km'));
        $this->assertFalse($errors->has('hours'));
        $this->assertFalse($errors->has('radius_km'));
    }

    public function test_actor_returns_the_authenticated_user(): void
    {
        $user = User::factory()->make();

        $this->actingAs($user);

        $this->assertSame($user, $this->double()->callActor());
    }

    public function test_actor_aborts_with_forbidden_without_an_authenticated_user(): void
    {
        try {
            $this->double()->callActor();

            $this->fail('Se esperaba un 403 sin usuario autenticado.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }

    /**
     * Minimal component that uses the trait and exposes it for the test.
     */
    private function double(): Component
    {
        return new class extends Component
        {
            use MapsActionErrors;

            public function callActor(): User
            {
                return $this->actor();
            }

            public function mapErrors(ValidationException $exception): void
            {
                $this->addFormErrors($exception);
            }

            public function render(): string
            {
                return '<div></div>';
            }
        };
    }
}
