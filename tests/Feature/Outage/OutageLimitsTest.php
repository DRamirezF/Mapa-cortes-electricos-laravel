<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Actions\Outages\CloseOutage;
use App\Actions\Outages\CreateOutage;
use App\Actions\Outages\UpdateOutage;
use App\Data\OutageData;
use App\Data\OutageUpdateData;
use App\Enums\OutageStatus;
use App\Exceptions\Outages\OutageLimitsMisconfigured;
use App\Exceptions\Outages\TooManyActiveOutages;
use App\Exceptions\Outages\TooManyOutages;
use App\Models\Outage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class OutageLimitsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<string> */
    private const ENV_KEYS = ['OUTAGES_MAX_PER_HOUR', 'OUTAGES_MAX_ACTIVE'];

    public function test_hourly_limit_is_enforced(): void
    {
        config(['outages.max_per_hour' => 2, 'outages.max_active' => 100]);
        $user = User::factory()->create();
        $action = new CreateOutage;

        $action->handle($user, $this->data());
        $action->handle($user, $this->data());

        try {
            $action->handle($user, $this->data());
            $this->fail('Expected TooManyOutages to be thrown.');
        } catch (TooManyOutages $e) {
            $this->assertGreaterThan(0, $e->retryAfterSeconds());
            $this->assertNotSame('', $e->userMessage());
        }

        $this->assertSame(2, Outage::where('user_id', $user->id)->count());
    }

    public function test_limits_have_default_values(): void
    {
        $config = $this->reloadOutagesConfig([]);

        $this->assertSame(5, $config['max_per_hour']);
        $this->assertSame(3, $config['max_active']);
    }

    public function test_configured_values_are_used(): void
    {
        $config = $this->reloadOutagesConfig([
            'OUTAGES_MAX_PER_HOUR' => '7',
            'OUTAGES_MAX_ACTIVE' => '2',
        ]);

        $this->assertSame(7, $config['max_per_hour']);
        $this->assertSame(2, $config['max_active']);
    }

    public function test_json_rendering_of_hourly_limit(): void
    {
        config(['outages.max_per_hour' => 4]);

        Route::get('/_test/outages/hourly-limit', fn (Request $request) => throw new TooManyOutages(
            retryAfter: (int) $request->query('retry'),
        ));

        $this->getJson('/_test/outages/hourly-limit?retry=90')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '90')
            ->assertJson([
                'message' => "You've reached the limit of 4 outages per hour. You can report again in 2 minutes.",
            ]);

        // Triangulation: a different limit and a wait that rounds to a single minute.
        config(['outages.max_per_hour' => 1]);

        $this->getJson('/_test/outages/hourly-limit?retry=30')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '30')
            ->assertJson([
                'message' => "You've reached the limit of 1 outage per hour. You can report again in 1 minute.",
            ]);
    }

    public function test_livewire_request_is_not_answered_with_the_custom_json(): void
    {
        config(['outages.max_per_hour' => 4]);

        // Production-like debug: the default handler answers "Server Error",
        // so finding the domain message would mean OUR JSON rendered. With
        // debug on, the default handler also echoes the message and the check
        // could not tell both responses apart.
        config(['app.debug' => false]);

        Route::get('/_test/outages/hourly-limit', fn (Request $request) => throw new TooManyOutages(
            retryAfter: (int) $request->query('retry'),
        ));

        // Assumption: `X-Livewire` is the Livewire 3 header (to confirm in M09).
        // Returning null only skips OUR JSON; Laravel's default handler still runs.
        $response = $this->getJson('/_test/outages/hourly-limit?retry=90', ['X-Livewire' => 'true']);

        $response->assertHeaderMissing('Retry-After');
        // A fragment without the apostrophe, on purpose: the real message is
        // "You've reached the limit of ...", and this must fail if OUR JSON renders.
        $this->assertStringNotContainsString(
            'reached the limit',
            (string) $response->getContent(),
        );
    }

    public function test_html_request_is_redirected_back_with_the_limit_error(): void
    {
        config(['outages.max_per_hour' => 4]);

        Route::post('/_test/outages/html-limit', fn () => throw new TooManyOutages(retryAfter: 90))
            ->middleware('web');

        // from() pins the referer so back() has a deterministic target.
        $this->from('/reports/create')
            ->post('/_test/outages/html-limit')
            ->assertRedirect('/reports/create')
            ->assertSessionHasErrors([
                'limit' => "You've reached the limit of 4 outages per hour. You can report again in 2 minutes.",
            ]);
    }

    public function test_json_rendering_of_active_limit(): void
    {
        config(['outages.max_active' => 2]);

        Route::get('/_test/outages/active-limit', fn () => throw new TooManyActiveOutages);

        $this->getJson('/_test/outages/active-limit')
            ->assertStatus(422)
            ->assertHeaderMissing('Retry-After')
            ->assertJson([
                'message' => 'You already have 2 active outages. Close one before creating another.',
            ]);

        // Triangulation: singular agreement when the configured maximum is one.
        config(['outages.max_active' => 1]);

        $this->getJson('/_test/outages/active-limit')
            ->assertStatus(422)
            ->assertJson([
                'message' => 'You already have 1 active outage. Close one before creating another.',
            ]);
    }

    public function test_api_request_without_accept_header_is_answered_with_json(): void
    {
        config(['outages.max_per_hour' => 4]);

        Route::get('/api/_test/outages/hourly-limit', fn (Request $request) => throw new TooManyOutages(
            retryAfter: (int) $request->query('retry'),
        ));

        // No Accept header at all: the request must still be treated as JSON
        // because it is an api/* route (shouldRenderJsonWhen), not because the
        // client asked for it. A plain get() would have fallen into back().
        $this->get('/api/_test/outages/hourly-limit?retry=90')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '90')
            ->assertJson([
                'message' => "You've reached the limit of 4 outages per hour. You can report again in 2 minutes.",
            ]);
    }

    public function test_domain_limit_rejections_are_not_reported_as_errors(): void
    {
        Log::spy();

        Route::get('/_test/outages/not-reported', fn () => throw new TooManyOutages(retryAfter: 90));

        $this->getJson('/_test/outages/not-reported')->assertStatus(429);

        // A limit rejection is an expected answer, not a failure: it must not
        // reach the error log (the operator log is only for misconfiguration).
        Log::shouldNotHaveReceived('error');
    }

    /**
     * A payload shaped like the validated array the form/API would hand over.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function data(array $overrides = []): OutageData
    {
        return OutageData::fromArray([
            'lat' => -34.6037,
            'lng' => -58.3816,
            'radius_km' => 5.0,
            'duration_type' => 'fixed',
            'hours' => 6,
            'description' => 'Test outage',
            ...$overrides,
        ]);
    }

    public function test_max_active_is_enforced(): void
    {
        config(['outages.max_per_hour' => 100, 'outages.max_active' => 2]);
        $user = User::factory()->create();
        Outage::factory()->active()->count(2)->for($user)->create();

        try {
            (new CreateOutage)->handle($user, $this->data());
            $this->fail('Expected TooManyActiveOutages to be thrown.');
        } catch (TooManyActiveOutages) {
            // Expected: the third active outage is rejected.
        }

        $this->assertSame(2, Outage::where('user_id', $user->id)->count());
    }

    public function test_rejected_by_active_limit_does_not_consume_hourly_quota(): void
    {
        config(['outages.max_per_hour' => 2, 'outages.max_active' => 1]);
        $user = User::factory()->create();
        $action = new CreateOutage;

        $first = $action->handle($user, $this->data());

        try {
            $action->handle($user, $this->data());
            $this->fail('Expected TooManyActiveOutages to be thrown.');
        } catch (TooManyActiveOutages) {
            // Expected: rejected by the active cap, not by the hourly limit.
        }

        // Free the active slot without touching the hourly counter.
        $first->forceFill(['status' => OutageStatus::Closed, 'closed_at' => now()])->save();

        // With max_per_hour = 2 this only passes if the rejected attempt did
        // not call hit(): otherwise the counter is at 2 and this throws.
        $action->handle($user, $this->data());

        $this->assertSame(2, Outage::where('user_id', $user->id)->count());
    }

    public function test_zero_hourly_limit_fails_closed(): void
    {
        config(['outages.max_per_hour' => 0, 'outages.max_active' => 100]);
        $user = User::factory()->create();

        try {
            (new CreateOutage)->handle($user, $this->data());
            $this->fail('Expected OutageLimitsMisconfigured to be thrown.');
        } catch (OutageLimitsMisconfigured $e) {
            // A permanent configuration error is not "wait one hour":
            // 503 without Retry-After and a neutral message (D134).
            $this->assertSame(503, $e->status());
            $this->assertNull($e->retryAfterSeconds());
            $this->assertSame('Reports cannot be created at this time.', $e->userMessage());
        }

        $this->assertSame(0, Outage::where('user_id', $user->id)->count());
    }

    public function test_zero_limit_fails_closed(): void
    {
        config(['outages.max_per_hour' => 100, 'outages.max_active' => 0]);
        $user = User::factory()->create();

        try {
            (new CreateOutage)->handle($user, $this->data());
            $this->fail('Expected OutageLimitsMisconfigured to be thrown.');
        } catch (OutageLimitsMisconfigured $e) {
            // Expected: a zero cap rejects every creation (D133) as a
            // misconfiguration, not as a business limit (D134).
            $this->assertSame(503, $e->status());
            $this->assertNull($e->retryAfterSeconds());
        }

        $this->assertSame(0, Outage::where('user_id', $user->id)->count());
    }

    public function test_misconfiguration_is_rendered_as_503_without_retry_after(): void
    {
        Route::get('/_test/outages/misconfigured', fn () => throw new OutageLimitsMisconfigured);

        $this->getJson('/_test/outages/misconfigured')
            ->assertStatus(503)
            ->assertHeaderMissing('Retry-After')
            ->assertJson(['message' => 'Reports cannot be created at this time.']);
    }

    public function test_invalid_limits_report_a_neutral_message_and_log_it(): void
    {
        Log::spy();
        $user = User::factory()->create();
        $action = new CreateOutage;
        $neutral = 'Reports cannot be created at this time.';

        config(['outages.max_per_hour' => 0, 'outages.max_active' => 100]);

        try {
            $action->handle($user, $this->data());
            $this->fail('Expected OutageLimitsMisconfigured to be thrown.');
        } catch (OutageLimitsMisconfigured $e) {
            // Never "You have reached the limit of 0 outages per hour".
            $this->assertSame($neutral, $e->userMessage());
        }

        config(['outages.max_per_hour' => 100, 'outages.max_active' => 0]);

        try {
            $action->handle($user, $this->data());
            $this->fail('Expected OutageLimitsMisconfigured to be thrown.');
        } catch (OutageLimitsMisconfigured $e) {
            // Never "You already have 0 active outages".
            $this->assertSame($neutral, $e->userMessage());
        }

        // The operator, not the user, gets the misconfiguration details.
        Log::shouldHaveReceived('error')->twice();
    }

    public function test_hourly_limit_counts_only_successful_creations(): void
    {
        config(['outages.max_per_hour' => 2, 'outages.max_active' => 1]);
        $user = User::factory()->create();
        $action = new CreateOutage;

        $first = $action->handle($user, $this->data());

        // Rejected by the active cap, not by the hourly limit.
        try {
            $action->handle($user, $this->data());
            $this->fail('Expected TooManyActiveOutages to be thrown.');
        } catch (TooManyActiveOutages) {
            // Expected: a rejected attempt must not call hit() (REQ-05).
        }

        // Free the active slot: the hourly counter is what matters now.
        $first->forceFill(['status' => OutageStatus::Closed, 'closed_at' => now()])->save();

        // Second success reaches the hourly cap exactly.
        $action->handle($user, $this->data());

        // Still rejected: if the previous attempt had consumed quota this
        // would have thrown already at the creation above.
        try {
            $action->handle($user, $this->data());
            $this->fail('Expected TooManyOutages to be thrown.');
        } catch (TooManyOutages $e) {
            $this->assertGreaterThan(0, $e->retryAfterSeconds());
        }

        $this->assertSame(2, Outage::where('user_id', $user->id)->count());
    }

    public function test_hourly_limit_is_per_user(): void
    {
        config(['outages.max_per_hour' => 1, 'outages.max_active' => 100]);
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $action = new CreateOutage;

        $action->handle($alice, $this->data());

        try {
            $action->handle($alice, $this->data());
            $this->fail('Expected TooManyOutages for the same user.');
        } catch (TooManyOutages) {
            // Expected: Alice's counter is full.
        }

        // Bob's own counter is untouched by Alice's limit.
        $action->handle($bob, $this->data());

        $this->assertSame(1, Outage::where('user_id', $alice->id)->count());
        $this->assertSame(1, Outage::where('user_id', $bob->id)->count());
    }

    public function test_hourly_limit_resets_after_window(): void
    {
        config(['outages.max_per_hour' => 1, 'outages.max_active' => 100]);
        $user = User::factory()->create();
        $action = new CreateOutage;

        $action->handle($user, $this->data());

        try {
            $action->handle($user, $this->data());
            $this->fail('Expected TooManyOutages inside the window.');
        } catch (TooManyOutages $e) {
            // Right after the hit almost a full hour is left.
            $this->assertGreaterThan(3500, $e->retryAfterSeconds());
        }

        // Past the one-hour window the limiter entry must be expired.
        $this->travel(2)->hours();

        $action->handle($user, $this->data());

        $this->assertSame(2, Outage::where('user_id', $user->id)->count());
    }

    public function test_closing_does_not_restore_hourly_quota(): void
    {
        config(['outages.max_per_hour' => 1, 'outages.max_active' => 100]);
        $user = User::factory()->create();
        $action = new CreateOutage;

        $outage = $action->handle($user, $this->data());
        (new CloseOutage)->handle($user, $outage);

        // Closing frees an active slot but gives no hourly quota back (REQ-06).
        try {
            $action->handle($user, $this->data());
            $this->fail('Expected TooManyOutages after closing.');
        } catch (TooManyOutages) {
            // Expected.
        }

        $this->assertSame(1, Outage::where('user_id', $user->id)->count());
    }

    public function test_editing_does_not_consume_or_restore_hourly_quota(): void
    {
        config(['outages.max_per_hour' => 2, 'outages.max_active' => 10]);
        $user = User::factory()->create();
        $action = new CreateOutage;

        // First creation consumes 1 of the 2 hourly slots.
        $outage = $action->handle($user, $this->data());

        // Editing must touch neither the counter nor the stored rows' quota.
        (new UpdateOutage)->handle($user, $outage, OutageUpdateData::fromArray([
            'duration_type' => 'fixed',
            'hours' => 1,
            'radius_km' => 3.0,
            'description' => 'Outage edited',
        ]));

        // Still one slot left: this passes only if the edit did not hit().
        $action->handle($user, $this->data());

        // And it is exhausted: this throws only if the edit did not clear().
        try {
            $action->handle($user, $this->data());
            $this->fail('Expected TooManyOutages to be thrown.');
        } catch (TooManyOutages $e) {
            $this->assertGreaterThan(0, $e->retryAfterSeconds());
        }

        $this->assertSame(2, Outage::where('user_id', $user->id)->count());
    }

    public function test_closing_an_active_outage_frees_a_slot(): void
    {
        config(['outages.max_per_hour' => 100, 'outages.max_active' => 1]);
        $user = User::factory()->create();
        $action = new CreateOutage;

        $outage = $action->handle($user, $this->data());

        try {
            $action->handle($user, $this->data());
            $this->fail('Expected TooManyActiveOutages while the first is active.');
        } catch (TooManyActiveOutages) {
            // Expected: the single slot is taken.
        }

        (new CloseOutage)->handle($user, $outage);

        $action->handle($user, $this->data());

        $this->assertSame(2, Outage::where('user_id', $user->id)->count());
    }

    public function test_expired_outage_is_not_active(): void
    {
        config(['outages.max_per_hour' => 100, 'outages.max_active' => 1]);
        $user = User::factory()->create();

        // status = active on purpose: only the scope's date filter excludes it.
        Outage::factory()->expired()->for($user)->create();

        (new CreateOutage)->handle($user, $this->data());

        $this->assertSame(2, Outage::where('user_id', $user->id)->count());
    }

    public function test_expired_outage_frees_a_slot(): void
    {
        config(['outages.max_per_hour' => 100, 'outages.max_active' => 1]);
        $user = User::factory()->create();
        $action = new CreateOutage;

        $action->handle($user, $this->data());

        // Past the 72-hour ceiling the first outage is no longer active (REQ-12).
        $this->travel(72)->hours();

        $action->handle($user, $this->data());

        $this->assertSame(2, Outage::where('user_id', $user->id)->count());
        $this->assertSame(1, Outage::where('user_id', $user->id)->active()->count());
    }

    /**
     * Loads config/outages.php with a controlled environment and restores the
     * real one afterwards, so the result never depends on the local .env.
     * Laravel reads environment values from $_SERVER, $_ENV and the process
     * environment, so all three are sanitized before requiring the file again.
     *
     * @param  array<string, string>  $env
     * @return array<string, mixed>
     */
    private function reloadOutagesConfig(array $env): array
    {
        $saved = [];

        foreach (self::ENV_KEYS as $key) {
            $saved[$key] = [
                'server' => $_SERVER[$key] ?? null,
                'env' => $_ENV[$key] ?? null,
                'putenv' => getenv($key) === false ? null : getenv($key),
            ];

            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);
        }

        foreach ($env as $key => $value) {
            $_SERVER[$key] = $value;
            $_ENV[$key] = $value;
            putenv("{$key}={$value}");
        }

        try {
            return require config_path('outages.php');
        } finally {
            foreach ($saved as $key => $values) {
                unset($_SERVER[$key], $_ENV[$key]);
                putenv($key);

                if ($values['server'] !== null) {
                    $_SERVER[$key] = $values['server'];
                }

                if ($values['env'] !== null) {
                    $_ENV[$key] = $values['env'];
                }

                if ($values['putenv'] !== null) {
                    putenv("{$key}={$values['putenv']}");
                }
            }
        }
    }
}
