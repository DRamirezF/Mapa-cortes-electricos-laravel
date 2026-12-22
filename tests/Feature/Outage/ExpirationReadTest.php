<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Enums\OutageStatus;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * A due outage is never read as active, even if the job never runs (L128, T12).
 *
 * None of these tests runs the job or the scheduler: they only exercise the
 * read side (scopes, isActive(), effectiveStatus()) and the Policy.
 */
final class ExpirationReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_due_outage_is_never_active_after_two_hours_without_the_job(): void
    {
        $this->freezeSecond();

        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create([
            'expires_at' => now()->addHour(),
        ]);

        // Two hours pass and neither the job nor the scheduler runs.
        $this->travel(2)->hours();

        $fresh = $outage->fresh();

        // Nobody persisted the change: the stored status is still Active.
        $this->assertSame(OutageStatus::Active, $fresh->status);
        $this->assertFalse($fresh->isActive());
        $this->assertSame(OutageStatus::Expired, $fresh->effectiveStatus());
        $this->assertSame(0, Outage::active()->count());

        // The owner cannot edit or close what the read already treats as expired.
        $this->assertFalse(Gate::forUser($owner)->allows('update', $fresh));
        $this->assertFalse(Gate::forUser($owner)->allows('close', $fresh));
    }

    public function test_a_fixed_outage_is_not_active_after_its_hours(): void
    {
        $this->freezeSecond();

        $outage = Outage::factory()->active()->create([
            'expires_at' => now()->addHours(6),
        ]);

        // Just before its hours it is still active.
        $this->travelTo($outage->expires_at->subSecond());
        $this->assertTrue($outage->fresh()->isActive());
        $this->assertSame(1, Outage::active()->count());

        // At expires_at it is not active any more: the exact instant is due.
        $this->travelTo($outage->expires_at);
        $this->assertFalse($outage->fresh()->isActive());
        $this->assertSame(0, Outage::active()->count());
        $this->assertSame(1, Outage::due()->count());
    }

    public function test_until_closed_is_active_just_before_72_hours_and_not_at_the_cap(): void
    {
        $this->freezeSecond();

        $outage = Outage::factory()->untilClosed()->create();

        // The ceiling lives in expires_at (created_at + 72 h): it is not reimplemented here.
        $this->assertTrue($outage->expires_at->equalTo($outage->created_at->addHours(72)));

        $this->travelTo($outage->expires_at->subSecond());
        $this->assertTrue($outage->fresh()->isActive());

        $this->travelTo($outage->expires_at);

        $fresh = $outage->fresh();

        $this->assertFalse($fresh->isActive());
        $this->assertSame(OutageStatus::Expired, $fresh->effectiveStatus());
    }
}
