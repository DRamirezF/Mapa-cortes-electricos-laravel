<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Enums\DurationType;
use App\Enums\OutageStatus;
use App\Models\Outage;
use App\Models\User;
use Database\Seeders\DemoOutagesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OutageFactoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_states_build_readable_outages(): void
    {
        $this->freezeTime();

        $active = Outage::factory()->active()->create();
        $expired = Outage::factory()->expired()->create();
        $closed = Outage::factory()->closed()->create();
        $untilClosed = Outage::factory()->untilClosed()->create();
        $covering = Outage::factory()->covering(-34.6037, -58.3816, 2000)->create();

        $this->assertTrue($active->isActive());
        $this->assertFalse($expired->isActive());
        $this->assertSame(OutageStatus::Closed, $closed->status);
        $this->assertNotNull($closed->closed_at);
        $this->assertSame(DurationType::UntilClosed, $untilClosed->duration_type);
        $this->assertSame(72, (int) $untilClosed->created_at->diffInHours($untilClosed->expires_at));
        $this->assertSame(2000, $covering->radius_m);
        $this->assertTrue(Outage::covering(-34.6037, -58.3816)->pluck('id')->contains($covering->id));
    }

    public function test_demo_seeder_creates_a_user_with_sample_outages(): void
    {
        $this->seed(DemoOutagesSeeder::class);

        $user = User::where('email', 'demo@example.com')->firstOrFail();

        $this->assertSame(7, Outage::where('user_id', $user->id)->count());
    }
}
