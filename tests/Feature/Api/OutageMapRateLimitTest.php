<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class OutageMapRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/outages?bbox=-58.45,-34.65,-58.30,-34.55';

    protected function setUp(): void
    {
        parent::setUp();

        config(['map.throttle_per_minute' => 3]);
    }

    public function test_the_fourth_request_is_429_with_retry_after(): void
    {
        foreach (range(1, 3) as $i) {
            $this->getJson(self::URL)->assertOk();
        }

        $response = $this->getJson(self::URL)
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Demasiadas solicitudes. Intenta de nuevo en unos segundos.');

        $this->assertGreaterThan(0, (int) $response->headers->get('Retry-After'));
        // X-RateLimit-*: [NOT VERIFIED] until seen in a real response.
    }

    public function test_the_limit_is_per_ip(): void
    {
        foreach (range(1, 3) as $i) {
            $this->getJson(self::URL)->assertOk();
        }

        $this->getJson(self::URL)->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])
            ->getJson(self::URL)
            ->assertOk();
    }

    public function test_invalid_requests_consume_the_limit(): void
    {
        // The throttle runs before validation: three 422 responses use up the quota.
        foreach (range(1, 3) as $i) {
            $this->getJson('/api/v1/outages?bbox=abc')->assertStatus(422);
        }

        $this->getJson(self::URL)->assertStatus(429);
    }
}
