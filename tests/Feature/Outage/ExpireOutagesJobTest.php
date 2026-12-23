<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Actions\Outages\ExpireOutage;
use App\Enums\OutageStatus;
use App\Jobs\ExpireOutages;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Attributes\UniqueFor;
use ReflectionClass;
use ReflectionProperty;
use Tests\TestCase;

/**
 * The job is thin infrastructure: it delegates the bulk UPDATE to the Action
 * and declares a bounded unique lock (REQ-07 to REQ-10, D137).
 */
final class ExpireOutagesJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_job_expires_only_due_active_rows(): void
    {
        $this->freezeSecond();

        $due = Outage::factory()->expired()->create();
        $future = Outage::factory()->active()->create();
        $closed = Outage::factory()->closed()->create();
        $alreadyExpired = Outage::factory()->expired()->create(['status' => OutageStatus::Expired]);

        (new ExpireOutages)->handle(new ExpireOutage);

        $this->assertSame(OutageStatus::Expired, $due->fresh()->status);
        $this->assertSame(OutageStatus::Active, $future->fresh()->status);
        $this->assertSame(OutageStatus::Closed, $closed->fresh()->status);
        $this->assertSame(OutageStatus::Expired, $alreadyExpired->fresh()->status);
    }

    public function test_running_the_job_twice_changes_nothing_the_second_time(): void
    {
        $this->freezeSecond();

        $due = Outage::factory()->expired()->create();

        (new ExpireOutages)->handle(new ExpireOutage);

        $afterFirstRun = $due->fresh();

        $this->assertSame(OutageStatus::Expired, $afterFirstRun->status);

        // Baseline: the first run did move updated_at to the frozen now().
        $this->assertTrue($afterFirstRun->updated_at->equalTo(now()));

        // One minute later the predicate no longer matches: no status, no updated_at.
        $this->travel(1)->minutes();

        (new ExpireOutages)->handle(new ExpireOutage);

        $afterSecondRun = $due->fresh();

        $this->assertSame(OutageStatus::Expired, $afterSecondRun->status);
        $this->assertTrue($afterFirstRun->updated_at->equalTo($afterSecondRun->updated_at));
    }

    public function test_the_job_touches_updated_at_only_on_the_rows_it_expires(): void
    {
        $this->freezeSecond();

        $old = now()->subHours(5);

        $due = Outage::factory()->expired()->create(['updated_at' => $old]);
        $untouched = Outage::factory()->active()->create(['updated_at' => $old]);
        $closed = Outage::factory()->closed()->create(['updated_at' => $old]);
        $alreadyExpired = Outage::factory()->expired()->create([
            'status' => OutageStatus::Expired,
            'updated_at' => $old,
        ]);

        (new ExpireOutages)->handle(new ExpireOutage);

        $this->assertTrue($due->fresh()->updated_at->equalTo(now()));
        $this->assertTrue($untouched->fresh()->updated_at->equalTo($old));
        $this->assertTrue($closed->fresh()->updated_at->equalTo($old));
        $this->assertTrue($alreadyExpired->fresh()->updated_at->equalTo($old));
    }

    public function test_the_job_leaves_expires_at_created_at_and_closed_at_alone(): void
    {
        $this->freezeSecond();

        $due = Outage::factory()->expired()->create();
        $closed = Outage::factory()->closed()->create();

        $dueBefore = $due->only(['expires_at', 'created_at', 'closed_at']);
        $closedBefore = $closed->only(['expires_at', 'created_at', 'closed_at']);

        (new ExpireOutages)->handle(new ExpireOutage);

        $dueAfter = $due->fresh()->only(['expires_at', 'created_at', 'closed_at']);
        $closedAfter = $closed->fresh()->only(['expires_at', 'created_at', 'closed_at']);

        $this->assertSame(OutageStatus::Expired, $due->fresh()->status);
        $this->assertTrue($dueBefore['expires_at']->equalTo($dueAfter['expires_at']));
        $this->assertTrue($dueBefore['created_at']->equalTo($dueAfter['created_at']));
        $this->assertNull($dueAfter['closed_at']);

        $this->assertSame(OutageStatus::Closed, $closed->fresh()->status);
        $this->assertTrue($closedBefore['expires_at']->equalTo($closedAfter['expires_at']));
        $this->assertTrue($closedBefore['created_at']->equalTo($closedAfter['created_at']));
        $this->assertTrue($closedBefore['closed_at']->equalTo($closedAfter['closed_at']));
    }

    public function test_the_job_declares_a_bounded_unique_lock(): void
    {
        $reflection = new ReflectionClass(ExpireOutages::class);

        $attribute = $reflection->getAttributes(UniqueFor::class);

        $this->assertCount(1, $attribute);
        $this->assertSame(300, $attribute[0]->newInstance()->uniqueFor);

        // The attribute is ignored unless the job is unique, and the queue
        // needs ShouldQueue to run it at all.
        $this->assertTrue($reflection->implementsInterface(ShouldBeUnique::class));
        $this->assertTrue($reflection->implementsInterface(ShouldQueue::class));

        $job = new ExpireOutages;

        $this->assertSame(1, $job->tries);
        $this->assertSame(30, $job->timeout);
    }

    public function test_the_job_payload_carries_no_report_or_user_data(): void
    {
        $email = 'owner-sentinel@example.test';
        $marker = 'sentinel-description-marker';

        $owner = User::factory()->create(['email' => $email]);
        Outage::factory()->expired()->for($owner)->create(['description' => $marker]);

        // The sentinels are really stored, so the absence below is meaningful.
        $this->assertDatabaseHas('users', ['email' => $email]);
        $this->assertDatabaseHas('outages', ['description' => $marker]);

        $reflection = new ReflectionClass(ExpireOutages::class);

        $this->assertNull($reflection->getConstructor());

        // The Queueable trait contributes the queue plumbing; the job itself
        // must add no data properties, only its two tuning knobs.
        $queueableProperties = array_map(
            fn (ReflectionProperty $property): string => $property->getName(),
            (new ReflectionClass(new class
            {
                use Queueable;
            }))->getProperties(),
        );

        $jobProperties = array_map(
            fn (ReflectionProperty $property): string => $property->getName(),
            $reflection->getProperties(),
        );

        $this->assertSame(
            ['tries', 'timeout'],
            array_values(array_diff($jobProperties, $queueableProperties)),
        );

        $payload = serialize(new ExpireOutages);

        $this->assertStringNotContainsString($marker, $payload);
        $this->assertStringNotContainsString($email, $payload);
    }
}
