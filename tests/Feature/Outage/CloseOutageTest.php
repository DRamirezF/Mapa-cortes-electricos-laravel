<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Actions\Outages\CloseOutage;
use App\Enums\OutageStatus;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CloseOutageTest extends TestCase
{
    use RefreshDatabase;

    private function close(User $user, Outage $outage): Outage
    {
        return (new CloseOutage)->handle($user, $outage);
    }

    /**
     * Runs the callback expecting it to fail, and returns the thrown error so
     * the test can inspect it.
     *
     * @param  class-string<\Throwable>  $expected
     */
    private function assertRejected(callable $callback, string $expected): \Throwable
    {
        try {
            $callback();
        } catch (\Throwable $thrown) {
            $this->assertInstanceOf($expected, $thrown, sprintf('Se lanzó %s en lugar de %s.', $thrown::class, $expected));

            return $thrown;
        }

        $this->fail(sprintf('Se esperaba %s y no se lanzó nada.', $expected));
    }

    /**
     * The persisted state a close is allowed to change (plus the columns it
     * must never touch). A rejected close must leave it exactly as it was.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Outage $outage): array
    {
        $fresh = $outage->fresh();

        return [
            'status' => $fresh->status,
            'closed_at' => $fresh->closed_at?->toIso8601String(),
            'expires_at' => $fresh->expires_at->toIso8601String(),
        ];
    }

    public function test_the_owner_closes_an_active_outage(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create();
        $expiresAt = $outage->expires_at;

        $closed = $this->close($owner, $outage);

        $this->assertSame(OutageStatus::Closed, $closed->status);
        $this->assertNotNull($closed->closed_at);
        $this->assertTrue($closed->closed_at->equalTo(now()));
        // Closing never moves the expiry.
        $this->assertTrue($closed->expires_at->equalTo($expiresAt));
        $this->assertSame(OutageStatus::Closed, $outage->fresh()->status);
    }

    public function test_closing_twice_is_idempotent(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create();

        $first = $this->close($owner, $outage);
        $second = $this->close($owner, $first);

        $this->assertSame(OutageStatus::Closed, $second->status);
        $this->assertTrue($first->closed_at->equalTo($second->closed_at));
        $this->assertTrue($second->closed_at->equalTo($outage->fresh()->closed_at));
    }

    public function test_a_stranger_cannot_close_and_nothing_changes(): void
    {
        $this->freezeSecond();
        $stranger = User::factory()->create();
        $outage = Outage::factory()->active()->create();
        $before = $this->snapshot($outage);

        $this->assertRejected(fn () => $this->close($stranger, $outage), AuthorizationException::class);

        $this->assertSame($before, $this->snapshot($outage));
    }

    public function test_an_expired_outage_cannot_be_closed(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->expired()->for($owner)->create();
        $before = $this->snapshot($outage);

        $this->assertRejected(fn () => $this->close($owner, $outage), AuthorizationException::class);

        $this->assertSame($before, $this->snapshot($outage));
    }

    public function test_the_locked_row_is_rechecked_after_a_concurrent_expiry(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create([
            'created_at' => now()->subHours(2),
            'expires_at' => now()->addHours(4),
        ]);

        // The in-memory instance still looks active, but the stored row has
        // expired meanwhile: only the re-read under lock can see it (D112).
        DB::update('update outages set expires_at = ? where id = ?', [now()->subMinute()->toDateTimeString(), $outage->id]);

        $this->assertTrue($outage->isActive());
        $before = $this->snapshot($outage);

        $this->assertRejected(fn () => $this->close($owner, $outage), AuthorizationException::class);

        $this->assertSame($before, $this->snapshot($outage));
    }

    public function test_an_already_closed_outage_keeps_its_closed_at(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->closed()->for($owner)->create(['closed_at' => now()->subMinutes(30)]);
        $before = $this->snapshot($outage);

        $closed = $this->close($owner, $outage);

        $this->assertSame(OutageStatus::Closed, $closed->status);
        $this->assertSame($before, $this->snapshot($outage));
    }

    public function test_a_closed_outage_is_no_longer_active(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create();

        $this->assertTrue(Outage::query()->active()->whereKey($outage->id)->exists());

        $this->close($owner, $outage);

        $this->assertFalse(Outage::query()->active()->whereKey($outage->id)->exists());
    }
}
