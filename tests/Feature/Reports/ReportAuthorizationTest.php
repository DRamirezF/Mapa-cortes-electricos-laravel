<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\Outage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Slice 1 of T011 (P6): who may enter the edit page. The Livewire-side IDOR,
 * payload and snapshot cases are slice 2 (P7).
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
}
