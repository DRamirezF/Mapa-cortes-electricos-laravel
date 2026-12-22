<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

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
