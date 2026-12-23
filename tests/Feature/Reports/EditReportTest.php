<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Data\OutageData;
use App\Enums\DurationType;
use App\Enums\OutageStatus;
use App\Livewire\Reports\Edit;
use App\Models\Outage;
use App\Models\User;
use App\Support\OutageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * T011: entry, authorization and the initial load (slice 1, P6) plus the
 * counter, saving and closing (slice 2, P7).
 */
final class EditReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_edit_page_loads(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(Edit::class, ['outage' => $outage])
            ->assertOk();
    }

    public function test_the_edit_page_shows_a_read_only_preview_map(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create(['radius_m' => 2500]);

        $component = Livewire::actingAs($user)->test(Edit::class, ['outage' => $outage]);

        $component->assertOk()->assertSeeHtml('data-map="preview"');

        $html = $component->html();
        $config = $this->mapConfig($html);

        $this->assertArrayHasKey('initial', $config);
        $this->assertSame(2.5, $config['initial']['radiusKm']);
        $this->assertIsNumeric($config['initial']['lat']);
        $this->assertIsNumeric($config['initial']['lng']);

        // The container stays out of the morph: one map after re-render (T21).
        $this->assertStringContainsString('wire:ignore', $html);

        // Desktop layout: map left, form right, with the map still a single
        // container that fills its column.
        $this->assertStringContainsString('lg:grid-cols-2', $html);
        $this->assertStringContainsString('lg:h-full', $html);
        $this->assertSame(1, substr_count($html, 'data-map="preview"'));

        // The slider moves the circle with the silent command, no request (T20).
        $this->assertStringContainsString('map:set-radius', $html);
        $this->assertStringNotContainsString('wire:model.live="form.radius_km"', $html);
    }

    public function test_the_initial_values_come_from_the_report(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create([
            'radius_m' => 2500,
            'duration_type' => DurationType::Fixed,
            'description' => 'Corte en el centro',
        ]);

        Livewire::actingAs($user)
            ->test(Edit::class, ['outage' => $outage])
            ->assertSet('outageId', $outage->id)
            ->assertSet('form.radius_km', OutageData::kilometersFromMeters(2500))
            ->assertSet('form.duration_type', 'fixed')
            // Editing works with a signed delta, so it starts at zero (D24).
            ->assertSet('form.hours', 0)
            ->assertSet('form.description', 'Corte en el centro')
            // Stored metres are shown through <x-radius>, not divided inline (D28).
            ->assertSee('2,5 km');
    }

    public function test_editing_updates_radius_hours_and_description(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create([
            'radius_m' => 1000,
            'description' => 'Corte viejo',
        ]);
        $originalExpiry = $outage->expires_at;

        Livewire::actingAs($user)
            ->test(Edit::class, ['outage' => $outage])
            ->set('form.radius_km', 2.5)
            ->set('form.description', 'Corte nuevo')
            ->call('adjust', 2)
            ->assertSet('form.hours', 2)
            ->call('update')
            ->assertHasNoErrors();

        $outage->refresh();

        $this->assertSame(2500, $outage->radius_m);
        $this->assertSame('Corte nuevo', $outage->description);
        $this->assertTrue($outage->expires_at->equalTo($originalExpiry->addHours(2)));
    }

    public function test_the_72_hour_ceiling_is_rejected_as_a_validation_error(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create(['expires_at' => now()->addHours(6)]);
        $originalExpiry = $outage->expires_at;

        $component = Livewire::actingAs($user)->test(Edit::class, ['outage' => $outage]);

        // The preview disables the buttons that would pass the ceiling (D151)...
        $this->assertTrue($component->instance()->canAdd(65));
        $this->assertFalse($component->instance()->canAdd(67));

        // ...and the server rejects it anyway: the Action is the authority.
        $component
            ->call('adjust', 70)
            ->call('update')
            ->assertHasErrors(['form.hours' => 'La duración no puede superar las 72 horas desde la creación.']);

        $this->assertTrue($outage->refresh()->expires_at->equalTo($originalExpiry));
    }

    public function test_a_delta_below_now_is_rejected(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create(['expires_at' => now()->addHours(6)]);
        $originalExpiry = $outage->expires_at;

        $component = Livewire::actingAs($user)->test(Edit::class, ['outage' => $outage]);

        // The floor is "now": a delta that lands on or before it is refused.
        $this->assertTrue($component->instance()->canAdd(-5));
        $this->assertFalse($component->instance()->canAdd(-6));

        $component
            ->call('adjust', -7)
            ->call('update')
            ->assertHasErrors(['form.hours' => 'La nueva duración debe quedar en el futuro.']);

        $this->assertTrue($outage->refresh()->expires_at->equalTo($originalExpiry));
    }

    public function test_an_outage_that_expires_while_the_form_is_open_cannot_be_saved(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create(['expires_at' => now()->addHour()]);
        $originalExpiry = $outage->expires_at;

        $component = Livewire::actingAs($user)->test(Edit::class, ['outage' => $outage]);

        // The report expires between the render and the save (T15).
        $this->travel(2)->hours();

        $component
            ->set('form.description', 'Cambio tardío')
            ->call('update')
            ->assertHasErrors(['form.hours' => 'Este corte ya venció y no se puede editar.']);

        $outage->refresh();

        $this->assertTrue($outage->expires_at->equalTo($originalExpiry));
        $this->assertNull($outage->description);
    }

    public function test_closing_from_the_edit_page_redirects_to_the_listing(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(Edit::class, ['outage' => $outage])
            ->call('close')
            ->assertHasNoErrors()
            ->assertRedirect(route('reports.index'));

        $outage->refresh();

        $this->assertSame(OutageStatus::Closed, $outage->status);
        $this->assertNotNull($outage->closed_at);
    }

    public function test_the_accumulated_hours_are_shown_from_the_preview(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create(['expires_at' => now()->addHours(6)]);

        $component = Livewire::actingAs($user)->test(Edit::class, ['outage' => $outage]);

        // The label shows the stored expiry plus the delta, in whole hours.
        $this->assertSame(6, $component->instance()->previewRemainingHours());
        $component->assertSee('Faltan 6 h');

        $component->call('adjust', 6);

        $this->assertSame(12, $component->instance()->previewRemainingHours());
        $component->assertSee('Faltan 12 h');
    }

    public function test_the_accumulated_hours_stand_out_in_the_markup(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create(['expires_at' => now()->addHours(6)]);

        $component = Livewire::actingAs($user)->test(Edit::class, ['outage' => $outage]);

        // The big number is the accumulated hours, with the preview expiry under it (D151).
        $component
            ->assertSeeHtml('data-hours-remaining')
            ->assertSeeHtml('text-lg font-semibold')
            ->assertSee('Faltan 6 h');

        // One reset control per breakpoint: the text link hides from lg, the
        // button hides below lg (max-lg:hidden cannot lose to inline-flex).
        $component
            ->assertSeeHtml('hover:text-text lg:hidden"')
            ->assertSeeHtml('max-lg:hidden"');

        $component->call('adjust', 6)->assertSee('Faltan 12 h');
    }

    public function test_the_hours_delta_resets_after_saving(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(Edit::class, ['outage' => $outage])
            ->call('adjust', 3)
            ->assertSet('form.hours', 3)
            ->call('update')
            ->assertHasNoErrors()
            // The delta is spent: the counter starts again from the saved expiry.
            ->assertSet('form.hours', 0);
    }

    public function test_the_radius_preview_renders_the_alpine_markup(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create(['radius_m' => 2500]);

        // Without a browser there is no Alpine: the markup is what we can check.
        Livewire::actingAs($user)
            ->test(Edit::class, ['outage' => $outage])
            ->assertSeeHtml('x-data="{ radius: 2.5 }"')
            ->assertSeeHtml('x-on:input')
            ->assertSeeHtml('x-text')
            // The slider preview never asks the server (T20).
            ->assertDontSeeHtml('wire:model.live="form.radius_km"');
    }

    public function test_the_counter_keeps_hours_within_the_ceiling_and_the_floor(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->create();

        $component = Livewire::actingAs($user)->test(Edit::class, ['outage' => $outage]);

        // The counter is a signed delta (D24) and "Borrar" returns it to zero.
        $component->call('adjust', 3)->assertSet('form.hours', 3);
        $component->call('resetHours')->assertSet('form.hours', 0);

        // until_closed has no counter: the delta is dropped (D151).
        $component->set('form.duration_type', 'until_closed')
            ->call('adjust', 6)
            ->assertSet('form.hours', null);

        // With until_closed the preview is the 72-hour safety ceiling.
        $this->assertTrue($component->instance()->previewExpiresAt()->equalTo(
            $outage->created_at->addHours(OutageRules::MAX_HOURS),
        ));

        // With a fixed duration the preview mirrors UpdateOutage::resolveExpiry().
        $component->set('form.duration_type', 'fixed')->set('form.hours', 2);

        $this->assertTrue($component->instance()->previewExpiresAt()->equalTo(
            $outage->expires_at->addHours(2),
        ));
    }

    /**
     * Extrae y decodifica el atributo data-map-config del HTML renderizado.
     *
     * @return array<string, mixed>
     */
    private function mapConfig(string $html): array
    {
        $this->assertSame(1, preg_match('/data-map-config="([^"]+)"/', $html, $matches));

        // El navegador decodifica las entidades al leer dataset; acá se imita.
        $payload = html_entity_decode($matches[1]);

        return json_decode($payload, true, flags: JSON_THROW_ON_ERROR);
    }
}
