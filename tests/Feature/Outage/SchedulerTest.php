<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Enums\OutageStatus;
use App\Jobs\ExpireOutages;
use App\Models\Outage;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * The scheduler is the safety net that persists expiration: one event every
 * minute, bounded overlap, one server, and one run catches up after a delay
 * (REQ-11, REQ-12, D137).
 */
final class SchedulerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_scheduler_registers_the_expire_job_every_minute(): void
    {
        // Booting any artisan command loads routes/console.php into the
        // Schedule singleton, which app(Schedule::class) then returns.
        $this->artisan('schedule:list')->assertSuccessful();

        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event): bool => $event->description === ExpireOutages::class);

        $this->assertCount(1, $events);

        $event = $events->first();

        $this->assertSame(ExpireOutages::class, $event->description);
        $this->assertSame('* * * * *', $event->expression);

        // withoutOverlapping(10): 10 minutes of mutex, not the 1440 default.
        $this->assertSame(10, $event->expiresAt);

        $this->assertTrue($event->onOneServer);
    }

    public function test_the_scheduler_dispatches_the_expire_job(): void
    {
        Queue::fake();

        $this->artisan('schedule:run')->assertSuccessful();

        Queue::assertPushed(ExpireOutages::class, 1);
    }

    public function test_the_scheduler_run_expires_due_rows_with_the_sync_queue(): void
    {
        $this->freezeSecond();

        $due = Outage::factory()->expired()->create();
        $future = Outage::factory()->active()->create();

        // phpunit.xml forces QUEUE_CONNECTION=sync: schedule:run executes the
        // job inline, so this covers the whole path scheduler -> job -> Action.
        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertSame(OutageStatus::Expired, $due->fresh()->status);
        $this->assertSame(OutageStatus::Active, $future->fresh()->status);
    }

    public function test_a_late_scheduler_catches_up_on_the_next_run(): void
    {
        $this->freezeSecond();

        Outage::factory()->expired()->count(3)->create();

        // Three hours with no scheduler: reading already excludes the rows
        // (D04, T12), but the persisted status is still behind.
        $this->travel(3)->hours();

        $this->assertSame(0, Outage::active()->count());
        $this->assertSame(3, Outage::query()->where('status', OutageStatus::Active)->count());

        // One run updates every due row, not only the last minute's.
        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertSame(3, Outage::query()->where('status', OutageStatus::Expired)->count());
        $this->assertSame(0, Outage::query()->where('status', OutageStatus::Active)->count());
    }
}
