<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Data\OutageData;
use App\Enums\DurationType;
use App\Livewire\Reports\Edit;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Slice 1 of T011 (P6): entry, authorization and the initial load of the edit
 * form. The counter, saving and closing are slice 2 (P7).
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
}
