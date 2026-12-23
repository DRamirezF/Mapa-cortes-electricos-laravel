<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Outage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

/**
 * Contrato HTTP del mapa público: ruta, errores JSON, activos,
 * intersección, lista blanca, fechas y headers (REQ-01, REQ-09..REQ-13,
 * REQ-22, REQ-23).
 *
 * Rojo esperado hasta C2: esta rama no tiene /api/v1/outages (A2 vive en
 * otra rama) ni OutageController (C2). Nada acá crea la ruta ni el
 * controlador.
 */
final class OutageMapEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const string URL = '/api/v1/outages';

    private const string BBOX = '-58.45,-34.65,-58.30,-34.55';

    public function test_the_route_is_named_and_versioned(): void
    {
        $this->assertTrue(Route::has('api.v1.outages.index'));
        $this->assertSame(url(self::URL), route('api.v1.outages.index'));
    }

    public function test_unknown_api_route_returns_json_404(): void
    {
        // No Accept header on purpose: the api/* group must render JSON 404
        // even when the client does not ask for it (T-A6), which getJson
        // would mask by sending Accept: application/json.
        $response = $this->get('/api/v1/nope')->assertNotFound();

        $this->assertStringStartsWith('application/json', (string) $response->headers->get('Content-Type'));
    }

    public function test_internal_errors_return_json_without_internals(): void
    {
        config(['app.debug' => false]);
        Route::get('/api/v1/boom', fn () => throw new RuntimeException('password de la base: secreto'));

        $response = $this->getJson('/api/v1/boom')->assertStatus(500);

        $response->assertJsonStructure(['message']);
        $this->assertSame('Server Error', $response->json('message'));
        $this->assertStringNotContainsString('secreto', (string) $response->getContent());
        $this->assertStringNotContainsString(RuntimeException::class, (string) $response->getContent());
    }

    public function test_only_active_outages_are_returned(): void
    {
        $this->freezeSecond();
        $active = Outage::factory()->covering(-34.60, -58.38, 2000)->create();
        $expired = Outage::factory()->covering(-34.60, -58.38, 2000)->expired()->create();
        $closed = Outage::factory()->covering(-34.60, -58.38, 2000)->closed()->create();

        $ids = $this->getJson(self::URL.'?bbox='.self::BBOX)->assertOk()->json('data.*.id');

        $this->assertContains($active->id, $ids);
        $this->assertNotContains($expired->id, $ids); // D04: vencido no aparece
        $this->assertNotContains($closed->id, $ids);
    }

    public function test_circles_that_intersect_the_bbox_are_returned(): void
    {
        $this->freezeSecond();
        $inside = Outage::factory()->covering(-34.60, -58.38, 500)->create();
        // Centro al este de maxLng (-58.30), a ~1.8 km: el círculo de 5 km toca el bbox.
        $touching = Outage::factory()->covering(-34.60, -58.28, 5000)->create();
        $far = Outage::factory()->covering(-34.60, -57.00, 500)->create();

        $ids = $this->getJson(self::URL.'?bbox='.self::BBOX)->assertOk()->json('data.*.id');

        $this->assertContains($inside->id, $ids);
        $this->assertContains($touching->id, $ids);
        $this->assertNotContains($far->id, $ids);
    }

    public function test_the_payload_is_the_exact_whitelist_without_pii(): void
    {
        $user = User::factory()->create(['name' => 'Ana Pérez', 'email' => 'ana@example.com']);
        $outage = Outage::factory()->for($user)->covering(-34.60, -58.38, 2000)
            ->create(['description' => 'Corte centro']);

        $response = $this->getJson(self::URL.'?bbox='.self::BBOX)->assertOk();
        $item = $response->json('data.0');

        // Lista blanca exacta, con orden: nada de más ni de menos.
        $this->assertSame(
            ['id', 'lat', 'lng', 'radius_m', 'started_at', 'expires_at', 'duration_type', 'description'],
            array_keys($item),
        );
        $this->assertSame($outage->id, $item['id']);
        $this->assertSame('Corte centro', $item['description']);
        $this->assertIsFloat($item['lat']);
        $this->assertIsInt($item['radius_m']);

        // Doble barrera: ni el autor ni sus datos, en ningún lugar del cuerpo.
        $content = $response->getContent();
        $this->assertStringNotContainsString('ana@example.com', $content);
        $this->assertStringNotContainsString('Ana Pérez', $content);
        $this->assertStringNotContainsString('user_id', $content);
        $this->assertStringNotContainsString('"location"', $content);
        $this->assertStringNotContainsString('"status"', $content);
        $this->assertStringNotContainsString('closed_at', $content);
        $this->assertStringNotContainsString('password', $content);
        $response->assertJsonMissing(['user_id' => $user->id]);
    }

    public function test_dates_are_iso8601_utc(): void
    {
        $this->freezeSecond();
        $outage = Outage::factory()->covering(-34.60, -58.38, 1000)->create();

        $item = $this->getJson(self::URL.'?bbox='.self::BBOX)->assertOk()->json('data.0');

        $this->assertSame($outage->created_at->toIso8601ZuluString(), $item['started_at']);
        $this->assertSame($outage->expires_at->toIso8601ZuluString(), $item['expires_at']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $item['started_at']);
    }

    public function test_results_are_capped_and_ordered_newest_first(): void
    {
        $this->freezeSecond();
        config(['map.max_results' => 2]);

        Outage::factory()->covering(-34.60, -58.38, 1000)->create(['created_at' => now()->subHours(3)]);
        $mid = Outage::factory()->covering(-34.60, -58.38, 1000)->create(['created_at' => now()->subHours(2)]);
        $new = Outage::factory()->covering(-34.60, -58.38, 1000)->create(['created_at' => now()->subHour()]);

        $first = $this->getJson(self::URL.'?bbox='.self::BBOX)->assertOk()->json('data.*.id');

        $this->assertSame([$new->id, $mid->id], $first);

        // Estable entre corridas aunque el orden llegue a la base: sin caché, misma respuesta.
        Cache::flush();
        $this->assertSame($first, $this->getJson(self::URL.'?bbox='.self::BBOX)->json('data.*.id'));
    }

    public function test_cache_control_is_set_on_success_only(): void
    {
        $ok = $this->getJson(self::URL.'?bbox='.self::BBOX)->assertOk();

        // Symfony sorts the Cache-Control directives alphabetically, so the
        // raw header reads "max-age=10, public": assert the directives, not their order.
        $directives = explode(', ', (string) $ok->headers->get('Cache-Control'));
        sort($directives);
        $this->assertSame(['max-age='.config('map.cache_ttl'), 'public'], $directives);

        $invalid = $this->getJson(self::URL.'?bbox=abc')->assertStatus(422);
        $this->assertStringNotContainsString('max-age', (string) $invalid->headers->get('Cache-Control'));
    }
}
