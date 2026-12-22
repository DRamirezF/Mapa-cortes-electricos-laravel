<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Actions\Outages\UpdateOutage;
use App\Data\OutageUpdateData;
use App\Enums\DurationType;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class UpdateOutageTest extends TestCase
{
    use RefreshDatabase;

    /**
     * A payload shaped like the validated array the form/API would hand over.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function data(array $overrides = []): OutageUpdateData
    {
        return OutageUpdateData::fromArray([
            'radius_km' => 7.5,
            'duration_type' => 'fixed',
            'hours' => 6,
            'description' => 'Corte editado',
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function update(User $user, Outage $outage, array $overrides = []): Outage
    {
        return (new UpdateOutage)->handle($user, $outage, $this->data($overrides));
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
     * The persisted state that an edit is allowed to change (plus status, which
     * it must never change). A rejected edit must leave it exactly as it was.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Outage $outage): array
    {
        $fresh = $outage->fresh();

        return [
            'radius_m' => $fresh->radius_m,
            'description' => $fresh->description,
            'duration_type' => $fresh->duration_type,
            'expires_at' => $fresh->expires_at->toIso8601String(),
            'status' => $fresh->status,
        ];
    }

    public function test_the_owner_edits_an_active_outage_and_the_delta_moves_the_expiry(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create(['expires_at' => now()->addHours(6)]);

        $updated = $this->update($owner, $outage, ['hours' => 6]);

        $this->assertSame(7500, $updated->radius_m);
        $this->assertSame('Corte editado', $updated->description);
        $this->assertSame(DurationType::Fixed, $updated->duration_type);
        $this->assertTrue($updated->expires_at->equalTo(now()->addHours(12)));
    }

    public function test_a_negative_delta_shortens_the_expiry(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create(['expires_at' => now()->addHours(6)]);

        $updated = $this->update($owner, $outage, ['hours' => -3]);

        $this->assertTrue($updated->expires_at->equalTo(now()->addHours(3)));
    }

    public function test_switching_to_until_closed_sets_the_72_hour_ceiling(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create();

        $updated = $this->update($owner, $outage, ['duration_type' => 'until_closed', 'hours' => null]);

        $this->assertSame(DurationType::UntilClosed, $updated->duration_type);
        $this->assertTrue($updated->expires_at->equalTo($updated->created_at->addHours(72)));
    }

    public function test_switching_from_until_closed_to_fixed_uses_now_plus_hours(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->untilClosed()->for($owner)->create();

        $updated = $this->update($owner, $outage, ['hours' => 5]);

        $this->assertSame(DurationType::Fixed, $updated->duration_type);
        $this->assertTrue($updated->expires_at->equalTo(now()->addHours(5)));
    }

    public function test_a_fixed_duration_without_hours_is_rejected(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create();

        $exception = $this->assertRejected(fn () => $this->update($owner, $outage, ['hours' => null]), ValidationException::class);

        $this->assertArrayHasKey('hours', $exception->errors());
    }

    public function test_exceeding_the_ceiling_is_rejected_and_changes_nothing(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create(['expires_at' => now()->addHours(6)]);
        $before = $this->snapshot($outage);

        $exception = $this->assertRejected(fn () => $this->update($owner, $outage, ['hours' => 70]), ValidationException::class);

        $this->assertSame('La duración no puede superar las 72 horas desde la creación.', $exception->errors()['hours'][0]);
        $this->assertSame($before, $this->snapshot($outage));
    }

    public function test_moving_the_expiry_to_the_past_is_rejected_and_changes_nothing(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create(['expires_at' => now()->addHours(6)]);
        $before = $this->snapshot($outage);

        $exception = $this->assertRejected(fn () => $this->update($owner, $outage, ['hours' => -6]), ValidationException::class);

        $this->assertSame('La nueva duración debe quedar en el futuro.', $exception->errors()['hours'][0]);
        $this->assertSame($before, $this->snapshot($outage));
    }

    public function test_a_stranger_cannot_edit_and_nothing_changes(): void
    {
        $this->freezeSecond();
        $stranger = User::factory()->create();
        $outage = Outage::factory()->active()->create();
        $before = $this->snapshot($outage);

        $this->assertRejected(fn () => $this->update($stranger, $outage), AuthorizationException::class);

        $this->assertSame($before, $this->snapshot($outage));
    }

    public function test_an_outage_that_expires_while_editing_is_rejected_and_changes_nothing(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->active()->for($owner)->create(['expires_at' => now()->addHour()]);
        $before = $this->snapshot($outage);

        $this->travel(2)->hours();

        $this->assertRejected(fn () => $this->update($owner, $outage), AuthorizationException::class);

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

        $this->assertRejected(fn () => $this->update($owner, $outage), AuthorizationException::class);
    }

    public function test_a_closed_outage_cannot_be_edited(): void
    {
        $this->freezeSecond();
        $owner = User::factory()->create();
        $outage = Outage::factory()->closed()->for($owner)->create();
        $before = $this->snapshot($outage);

        $this->assertRejected(fn () => $this->update($owner, $outage), AuthorizationException::class);

        $this->assertSame($before, $this->snapshot($outage));
    }
}
