<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Exceptions\Outages\TooManyActiveOutages;
use App\Exceptions\Outages\TooManyOutages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

final class OutageLimitsTest extends TestCase
{
    /** @var list<string> */
    private const ENV_KEYS = ['OUTAGES_MAX_PER_HOUR', 'OUTAGES_MAX_ACTIVE'];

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
                'message' => 'Llegaste al límite de 4 reportes por hora. Puedes volver a reportar en 2 minutos.',
            ]);

        // Triangulation: a different limit and a wait that rounds to a single minute.
        config(['outages.max_per_hour' => 1]);

        $this->getJson('/_test/outages/hourly-limit?retry=30')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '30')
            ->assertJson([
                'message' => 'Llegaste al límite de 1 reporte por hora. Puedes volver a reportar en 1 minuto.',
            ]);
    }

    public function test_livewire_request_is_not_answered_with_the_custom_json(): void
    {
        config(['outages.max_per_hour' => 4]);

        Route::get('/_test/outages/hourly-limit', fn (Request $request) => throw new TooManyOutages(
            retryAfter: (int) $request->query('retry'),
        ));

        // Assumption: `X-Livewire` is the Livewire 3 header (to confirm in M09).
        // Returning null only skips OUR JSON; Laravel's default handler still runs.
        $response = $this->getJson('/_test/outages/hourly-limit?retry=90', ['X-Livewire' => 'true']);

        $response->assertHeaderMissing('Retry-After');
        $this->assertStringNotContainsString(
            'Llegaste al límite',
            (string) $response->getContent(),
        );
    }

    public function test_json_rendering_of_active_limit(): void
    {
        config(['outages.max_active' => 2]);

        Route::get('/_test/outages/active-limit', fn () => throw new TooManyActiveOutages);

        $this->getJson('/_test/outages/active-limit')
            ->assertStatus(422)
            ->assertHeaderMissing('Retry-After')
            ->assertJson([
                'message' => 'Ya tienes 2 cortes activos. Cierra uno antes de crear otro.',
            ]);

        // Triangulation: singular agreement when the configured maximum is one.
        config(['outages.max_active' => 1]);

        $this->getJson('/_test/outages/active-limit')
            ->assertStatus(422)
            ->assertJson([
                'message' => 'Ya tienes 1 corte activo. Cierra uno antes de crear otro.',
            ]);
    }

    /**
     * Loads config/outages.php with a controlled environment and restores the
     * real one afterwards, so the result never depends on the local .env.
     * Laravel's env() reads $_SERVER, $_ENV and getenv(), so all three are
     * sanitized before requiring the file again.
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
