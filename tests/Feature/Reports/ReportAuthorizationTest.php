<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Enums\OutageStatus;
use App\Livewire\Reports\Edit;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;
use Throwable;

/**
 * T011: who may enter the edit page (P6) and the Livewire-side IDOR, payload
 * and snapshot cases (P7).
 */
final class ReportAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_user_cannot_open_the_edit_page_of_another_users_report(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $outage = Outage::factory()->for($owner)->create();

        $this->actingAs($intruder)
            ->get(route('reports.edit', $outage))
            ->assertForbidden();
    }

    public function test_an_expired_report_cannot_be_opened_for_editing(): void
    {
        $user = User::factory()->create();
        $outage = Outage::factory()->for($user)->expired()->create();

        $this->actingAs($user)
            ->get(route('reports.edit', $outage))
            ->assertForbidden();
    }

    public function test_tampering_with_the_locked_id_does_not_edit_a_foreign_report(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $foreign = Outage::factory()->for($owner)->create(['radius_m' => 1000]);
        $own = Outage::factory()->for($intruder)->create();

        $component = Livewire::actingAs($intruder)->test(Edit::class, ['outage' => $own]);

        // Q5: in Livewire 4 a request that writes a #[Locked] property is
        // rejected with CannotUpdateLockedPropertyException, so the client
        // cannot retarget the component to a foreign report.
        try {
            $component->set('outageId', $foreign->id);
            $this->fail('Writing the locked id should have been rejected.');
        } catch (CannotUpdateLockedPropertyException) {
            // Expected branch: the write never lands.
        }

        $this->assertSame($own->id, $component->instance()->outageId);
        $this->assertSame(1000, $foreign->refresh()->radius_m);
    }

    public function test_a_user_cannot_edit_another_users_report_from_livewire(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $outage = Outage::factory()->for($owner)->create(['radius_m' => 1000]);

        // Mount authorizes even when the component is reached outside the
        // reports.* route (the Policy is the border, D112).
        Livewire::actingAs($intruder)
            ->test(Edit::class, ['outage' => $outage])
            ->assertForbidden();

        $this->assertSame(1000, $outage->refresh()->radius_m);
    }

    public function test_the_payload_cannot_override_owner_or_status(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $outage = Outage::factory()->for($owner)->create(['status' => OutageStatus::Active]);
        $originalExpiry = $outage->expires_at;

        $component = Livewire::actingAs($owner)->test(Edit::class, ['outage' => $outage]);

        // Trust fields do not exist on the form object (S05): there is
        // nothing the client could bind them to.
        $form = $component->instance()->form->all();

        $this->assertArrayNotHasKey('user_id', $form);
        $this->assertArrayNotHasKey('status', $form);
        $this->assertArrayNotHasKey('expires_at', $form);

        // Writing them anyway changes neither the owner nor the state.
        foreach ([
            'form.user_id' => $other->id,
            'form.status' => OutageStatus::Closed->value,
            'form.expires_at' => now()->addYear()->toDateTimeString(),
        ] as $field => $value) {
            try {
                $component->set($field, $value);
            } catch (Throwable) {
                // Livewire may refuse the write; either way the row must not change.
            }
        }

        $component->call('update')->assertHasNoErrors();

        $outage->refresh();

        $this->assertSame($owner->id, $outage->user_id);
        $this->assertSame(OutageStatus::Active, $outage->status);
        $this->assertTrue($outage->expires_at->equalTo($originalExpiry));
    }

    public function test_the_snapshot_does_not_carry_foreign_personal_data(): void
    {
        $owner = User::factory()->create(['name' => 'Dueña Original', 'email' => 'duena@example.test']);
        User::factory()->create(['email' => 'ajeno@example.test']);

        $outage = Outage::factory()->for($owner)->create(['description' => 'Corte del centro']);

        $snapshot = json_encode(
            Livewire::actingAs($owner)->test(Edit::class, ['outage' => $outage])->getData(),
        );

        $this->assertIsString($snapshot);
        $this->assertStringNotContainsString('duena@example.test', $snapshot);
        $this->assertStringNotContainsString('ajeno@example.test', $snapshot);
        $this->assertStringNotContainsString('Dueña Original', $snapshot);
        // The raw geography column never travels to the client either.
        $this->assertStringNotContainsString('location', $snapshot);
    }

    public function test_the_forbidden_page_is_styled(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $outage = Outage::factory()->for($owner)->create();

        $this->actingAs($intruder)
            ->get(route('reports.edit', $outage))
            ->assertForbidden()
            ->assertSee('Acceso denegado')
            ->assertSee('Volver al inicio');
    }
}
