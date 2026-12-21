<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Models\Outage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

final class OutagePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_owner_can_view_update_and_close_an_active_outage(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create();

        $this->assertTrue(Gate::forUser($owner)->allows('view', $outage));
        $this->assertTrue(Gate::forUser($owner)->allows('update', $outage));
        $this->assertTrue(Gate::forUser($owner)->allows('close', $outage));
    }

    public function test_a_stranger_cannot_view_update_or_close_an_outage(): void
    {
        $this->freezeTime();
        $stranger = User::factory()->create();
        $outage = Outage::factory()->active()->create();

        $this->assertFalse(Gate::forUser($stranger)->allows('view', $outage));
        $this->assertFalse(Gate::forUser($stranger)->allows('update', $outage));
        $this->assertFalse(Gate::forUser($stranger)->allows('close', $outage));
    }

    public function test_an_expired_outage_cannot_be_updated_or_closed_even_by_its_owner(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $outage = Outage::factory()->expired()->for($owner)->create();

        $this->assertTrue(Gate::forUser($owner)->allows('view', $outage));
        $this->assertFalse(Gate::forUser($owner)->allows('update', $outage));
        $this->assertFalse(Gate::forUser($owner)->allows('close', $outage));
    }

    public function test_a_closed_outage_can_be_closed_again_but_not_updated(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $outage = Outage::factory()->closed()->for($owner)->create();

        $this->assertTrue(Gate::forUser($owner)->allows('close', $outage));
        $this->assertFalse(Gate::forUser($owner)->allows('update', $outage));
    }

    public function test_any_authenticated_user_can_create_an_outage(): void
    {
        $user = User::factory()->create();

        $this->assertTrue(Gate::forUser($user)->allows('create', Outage::class));
    }
}
