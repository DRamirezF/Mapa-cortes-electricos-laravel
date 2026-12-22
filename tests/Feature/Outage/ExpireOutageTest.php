<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Actions\Outages\ExpireOutage;
use App\Enums\OutageStatus;
use App\Models\Outage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ExpireOutageTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_expires_only_the_due_active_outages(): void
    {
        $this->freezeSecond();

        $due = Outage::factory()->expired()->create();
        $future = Outage::factory()->active()->create();
        $closed = Outage::factory()->closed()->create();
        $alreadyExpired = Outage::factory()->expired()->create(['status' => OutageStatus::Expired]);

        $affected = (new ExpireOutage)->handle();

        $this->assertSame(1, $affected);
        $this->assertSame(OutageStatus::Expired, $due->fresh()->status);
        $this->assertSame(OutageStatus::Active, $future->fresh()->status);
        $this->assertSame(OutageStatus::Closed, $closed->fresh()->status);
        $this->assertSame(OutageStatus::Expired, $alreadyExpired->fresh()->status);
    }

    public function test_running_it_twice_affects_nothing_the_second_time(): void
    {
        $this->freezeSecond();

        Outage::factory()->expired()->create();

        $this->assertSame(1, (new ExpireOutage)->handle());
        $this->assertSame(0, (new ExpireOutage)->handle());
    }
}
