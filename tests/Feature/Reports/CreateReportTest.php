<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Livewire\Forms\OutageForm;
use App\Livewire\Reports\Create;
use App\Models\Outage;
use App\Models\User;
use App\Support\OutageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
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
    use RefreshDatabase;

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
            ->set('form.description', '')
            ->call('save')
            ->assertHasNoErrors('form.description');
    }

    public function test_the_location_is_required_to_validate(): void
    {
        Livewire::test(FormHarness::class)
            ->call('save')
            ->assertHasErrors(['form.lat', 'form.lng']);
    }

    public function test_the_textarea_renders_its_inline_error(): void
    {
        $this->withViewErrors(['form.description' => 'Description cannot exceed 500 characters.'])
            ->blade('<x-textarea name="form.description" label="Description" rows="5">Hello</x-textarea>')
            ->assertSee('<textarea', false)
            ->assertSee('rows="5"', false)
            ->assertSee('Description')
            ->assertSee('Hello')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="form.description-error"', false)
            ->assertSee('role="alert"', false)
            ->assertSee('id="form.description-error"', false)
            ->assertSee('Description cannot exceed 500 characters.');
    }

    public function test_the_textarea_omits_error_attributes_when_valid(): void
    {
        $this->withViewErrors([])
            ->blade('<x-textarea name="form.description" label="Description">Hello</x-textarea>')
            ->assertSee('<textarea', false)
            ->assertSee('rows="4"', false)
            ->assertSee('Hello')
            ->assertDontSee('aria-invalid', false)
            ->assertDontSee('aria-describedby', false)
            ->assertDontSee('role="alert"', false);
    }

    public function test_creating_a_valid_report_persists_it_for_the_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->validCreate($user)
            ->set('form.description', 'Outage in the center')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('reports.index'));

        $this->assertDatabaseHas('outages', [
            'user_id' => $user->id,
            'radius_m' => 5000,
            'description' => 'Outage in the center',
        ]);
    }

    public function test_creation_is_rejected_with_invalid_data(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)
            ->test(Create::class)
            ->set('form.lat', null)
            ->set('form.lng', null)
            ->set('form.radius_km', 30)
            ->set('form.hours', 0)
            ->set('form.description', str_repeat('a', 501))
            ->call('save')
            ->assertHasErrors([
                'form.lat',
                'form.lng',
                'form.radius_km',
                'form.hours',
                'form.description',
            ]);

        $this->assertDatabaseCount('outages', 0);
    }

    public function test_setting_the_point_stores_coordinates_in_the_form(): void
    {
        $user = User::factory()->create();

        Outage::factory()->for($user)->active()->covering(-34.60, -58.38)->create();

        Livewire::actingAs($user)
            ->test(Create::class)
            ->call('setPoint', -34.60, -58.38)
            ->assertSet('form.lat', -34.60)
            ->assertSet('form.lng', -58.38)
            ->assertSet('nearbyCount', 1)
            ->assertSee('There is already 1 report near that point.');
    }

    public function test_the_nearby_count_sentence_is_pluralized_in_english(): void
    {
        $user = User::factory()->create();

        Outage::factory()->for($user)->active()->covering(-34.60, -58.38)->count(2)->create();

        Livewire::actingAs($user)
            ->test(Create::class)
            ->call('setPoint', -34.60, -58.38)
            ->assertSet('nearbyCount', 2)
            ->assertSee('There are already 2 reports near that point.');
    }

    public function test_the_radius_limits_come_from_the_shared_rules(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(Create::class)
            ->assertSeeHtml('min="'.OutageRules::MIN_RADIUS_KM.'"')
            ->assertSeeHtml('max="'.OutageRules::MAX_RADIUS_KM.'"')
            ->assertSeeHtml('step="'.OutageRules::MIN_RADIUS_KM.'"')
            ->assertSeeHtml('maxlength="'.OutageRules::MAX_DESCRIPTION.'"');
    }

    public function test_saving_goes_through_the_create_action(): void
    {
        $user = User::factory()->create();
        $key = "outages:create:{$user->id}";

        RateLimiter::clear($key);

        $this->validCreate($user)
            ->call('save')
            ->assertHasNoErrors();

        // Only CreateOutage consumes quota (D26): a direct Eloquent insert
        // would leave the limiter untouched, so the hit proves delegation.
        $this->assertSame(1, RateLimiter::attempts($key));
        $this->assertDatabaseCount('outages', 1);
    }

    public function test_hitting_the_active_reports_limit_shows_a_limit_error(): void
    {
        config(['outages.max_active' => 1]);

        $user = User::factory()->create();

        Outage::factory()->for($user)->active()->create();

        $this->validCreate($user)
            ->call('save')
            ->assertHasErrors('limit');

        $this->assertDatabaseCount('outages', 1);
    }

    public function test_hitting_the_creation_rate_limit_shows_a_limit_error(): void
    {
        config(['outages.max_per_hour' => 1]);

        $user = User::factory()->create();
        $key = "outages:create:{$user->id}";

        RateLimiter::clear($key);
        RateLimiter::hit($key, 3600);

        $this->validCreate($user)
            ->call('save')
            ->assertHasErrors('limit');

        $this->assertDatabaseCount('outages', 0);
    }

    public function test_the_map_container_is_isolated_from_the_morph(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('reports.create'))
            ->assertOk()
            ->assertSeeHtml('wire:ignore')
            ->assertSeeHtml('data-map="picker"');
    }

    public function test_the_save_button_shows_a_loading_state(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(Create::class)
            ->assertSeeHtml('wire:loading')
            ->assertSeeHtml('wire:target="save"');
    }

    public function test_each_field_renders_its_inline_error(): void
    {
        Livewire::actingAs(User::factory()->create())
            ->test(Create::class)
            ->set('form.lat', null)
            ->set('form.lng', null)
            ->set('form.radius_km', 30)
            ->set('form.hours', 0)
            ->set('form.description', str_repeat('a', 501))
            ->call('save')
            ->assertSee('Latitude is required.')
            ->assertSee('Longitude is required.')
            ->assertSee('The radius must be between 0.5 and 25 km.')
            ->assertSee('The duration must be between 1 and 72 hours.')
            ->assertSee('The description cannot exceed 500 characters.');
    }

    public function test_the_map_contract_is_documented(): void
    {
        $source = (string) file_get_contents(resource_path('js/map/outage-map.js'));

        foreach (['map:point-selected', 'map:radius-changed', 'map:set-point', 'map:set-radius'] as $event) {
            $this->assertStringContainsString($event, $source, "The {$event} contract is not documented.");
        }

        $this->assertStringContainsString('Commands', $source);
    }

    private function validForm(): Testable
    {
        return Livewire::test(FormHarness::class)
            ->set('form.lat', -34.60)
            ->set('form.lng', -58.38);
    }

    private function validCreate(User $user): Testable
    {
        return Livewire::actingAs($user)
            ->test(Create::class)
            ->set('form.lat', -34.60)
            ->set('form.lng', -58.38)
            ->set('form.radius_km', 5)
            ->set('form.duration_type', 'fixed')
            ->set('form.hours', 24);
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
