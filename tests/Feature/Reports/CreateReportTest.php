<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Livewire\Forms\OutageForm;
use App\Support\OutageRules;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Slice 1 of T008 (P4): the Form Object and the textarea component, validated
 * through a minimal harness so the page is not needed yet (the page tests are
 * slice 2, P5).
 */
final class CreateReportTest extends TestCase
{
    public function test_the_form_rules_come_from_the_shared_outage_rules(): void
    {
        $shared = OutageRules::rules();
        $rules = Livewire::test(FormHarness::class)->instance()->form->getRules();

        $this->assertSame(array_keys($shared), array_keys($rules));

        foreach ($shared as $field => $sharedRules) {
            $this->assertSame(
                $this->normalizeRules($sharedRules),
                $this->normalizeRules($rules[$field]),
                "Rules for '{$field}' diverge from OutageRules.",
            );
        }
    }

    /**
     * Rule objects (e.g. Rule::enum) are value objects compared by identity;
     * normalize them to strings so the comparison stays strict.
     *
     * @param  array<int, mixed>  $rules
     * @return array<int, string>
     */
    private function normalizeRules(array $rules): array
    {
        return array_map(
            static fn (mixed $rule): string => is_object($rule) ? $rule::class.':'.$rule : (string) $rule,
            $rules,
        );
    }

    public function test_the_radius_is_rejected_outside_the_allowed_range(): void
    {
        foreach ([0.4, 25.5, 30] as $radius) {
            $this->validForm()
                ->set('form.radius_km', $radius)
                ->call('save')
                ->assertHasErrors('form.radius_km');
        }

        foreach ([0.5, 25] as $radius) {
            $this->validForm()
                ->set('form.radius_km', $radius)
                ->call('save')
                ->assertHasNoErrors('form.radius_km');
        }
    }

    public function test_hours_are_rejected_outside_the_allowed_range(): void
    {
        foreach ([0, 73] as $hours) {
            $this->validForm()
                ->set('form.hours', $hours)
                ->call('save')
                ->assertHasErrors('form.hours');
        }

        foreach ([1, 72] as $hours) {
            $this->validForm()
                ->set('form.hours', $hours)
                ->call('save')
                ->assertHasNoErrors('form.hours');
        }
    }

    public function test_until_closed_does_not_require_hours(): void
    {
        $this->validForm()
            ->set('form.duration_type', 'until_closed')
            ->set('form.hours', null)
            ->call('save')
            ->assertHasNoErrors('form.hours');
    }

    public function test_creation_is_rejected_with_a_description_over_500(): void
    {
        $this->validForm()
            ->set('form.description', str_repeat('a', 501))
            ->call('save')
            ->assertHasErrors('form.description');

        foreach ([str_repeat('a', 500), ''] as $description) {
            $this->validForm()
                ->set('form.description', $description)
                ->call('save')
                ->assertHasNoErrors('form.description');
        }
    }

    public function test_the_description_is_optional(): void
    {
        $this->validForm()
            ->call('save')
            ->assertHasNoErrors();
    }

    public function test_the_location_is_required_to_validate(): void
    {
        Livewire::test(FormHarness::class)
            ->call('save')
            ->assertHasErrors(['form.lat', 'form.lng']);
    }

    public function test_the_textarea_renders_its_inline_error(): void
    {
        $this->withViewErrors(['form.description' => 'La descripción no puede superar los 500 caracteres.'])
            ->blade('<x-textarea name="form.description" label="Descripción" rows="5">Hola</x-textarea>')
            ->assertSee('<textarea', false)
            ->assertSee('rows="5"', false)
            ->assertSee('Descripción')
            ->assertSee('Hola')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="form.description-error"', false)
            ->assertSee('role="alert"', false)
            ->assertSee('id="form.description-error"', false)
            ->assertSee('La descripción no puede superar los 500 caracteres.');
    }

    public function test_the_textarea_omits_error_attributes_when_valid(): void
    {
        $this->withViewErrors([])
            ->blade('<x-textarea name="form.description" label="Descripción">Hola</x-textarea>')
            ->assertSee('<textarea', false)
            ->assertSee('Hola')
            ->assertDontSee('aria-invalid', false)
            ->assertDontSee('aria-describedby', false)
            ->assertDontSee('role="alert"', false);
    }

    private function validForm(): Testable
    {
        return Livewire::test(FormHarness::class)
            ->set('form.lat', -34.60)
            ->set('form.lng', -58.38);
    }
}

/**
 * Minimal Livewire component that owns the form object, as in the Livewire
 * form-object documentation, so the Form Object is validated without the page.
 */
final class FormHarness extends Component
{
    public OutageForm $form;

    public function mount(): void
    {
        $this->form = new OutageForm($this, 'form');
    }

    public function save(): void
    {
        $this->form->validate();
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
