<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\Outage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Validación del bbox del mapa público (REQ-02..REQ-08).
 *
 * La ruta y el controlador llegan en A2/C2, así que el rojo se mantiene hasta
 * C2: antes de A2 la respuesta es 404 y, entre A2 y C2, puede ser un 500 si la
 * ruta existe pero el controlador todavía no está completo (rojo documentado
 * en tasks.md, T-A3).
 */
final class OutageMapValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Outage::factory()->create();
    }

    private function mapUrl(string $bbox): string
    {
        return '/api/v1/outages?bbox='.urlencode($bbox);
    }

    public function test_missing_bbox_is_422(): void
    {
        $this->getJson('/api/v1/outages')
            ->assertStatus(422)
            ->assertJsonPath('message', 'El parámetro bbox es obligatorio.')
            ->assertJsonPath('errors.bbox.0', 'El parámetro bbox es obligatorio.');
    }

    public function test_empty_bbox_is_422(): void
    {
        $this->getJson($this->mapUrl(''))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'El parámetro bbox es obligatorio.');
    }

    public function test_valid_bbox_is_rejected_when_the_area_cap_is_misconfigured(): void
    {
        // Fail closed: sin un tope de área positivo se rechaza incluso un bbox válido.
        config(['map.max_bbox_area' => 0]);

        $this->getJson($this->mapUrl('-1,-1,1,1'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'El área visible es demasiado grande; acerca el mapa.');
    }

    public function test_malformed_bbox_is_422(): void
    {
        // "1,2,3,4\n" is not tested: Laravel's TrimStrings middleware strips the
        // trailing newline before validation, so the regex never sees it raw.
        // The pattern still ends in /D as defense in depth.
        $malformed = ['abc', '1,2,3', '1,2,3,4,5', '1, 2, 3, 4', '1;2;3;4', '1.2.3.4', '+1,2,3,4', '1e2,0,1,0', "1,2\n3,4"];

        foreach ($malformed as $bbox) {
            $this->getJson($this->mapUrl($bbox))
                ->assertStatus(422)
                ->assertJsonValidationErrors('bbox')
                ->assertJsonPath('errors.bbox.0', 'El bbox debe tener el formato minLng,minLat,maxLng,maxLat.');
        }
    }

    public function test_out_of_range_bbox_is_422(): void
    {
        $outOfRange = ['0,0,181,1', '-180.5,-90,-179,90', '0,0,1,91', '-181,0,0,1', '0,-91,1,0'];

        foreach ($outOfRange as $bbox) {
            $this->getJson($this->mapUrl($bbox))
                ->assertStatus(422)
                ->assertJsonValidationErrors('bbox')
                ->assertJsonPath('errors.bbox.0', 'El bbox está fuera de rango: latitud -90..90 y longitud -180..180.');
        }
    }

    public function test_inverted_or_degenerate_bbox_is_422(): void
    {
        $inverted = ['1,0,-1,1', '0,1,1,-1', '1,1,1,1'];

        foreach ($inverted as $bbox) {
            $this->getJson($this->mapUrl($bbox))
                ->assertStatus(422)
                ->assertJsonValidationErrors('bbox')
                ->assertJsonPath('errors.bbox.0', 'El bbox debe cumplir minLng < maxLng y minLat < maxLat.');
        }
    }

    public function test_bbox_over_the_area_cap_is_422(): void
    {
        // 360 × 180 = 64 800 grados², muy por encima del tope de 4.
        $this->getJson($this->mapUrl('-180,-90,180,90'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'El área visible es demasiado grande; acerca el mapa.');
    }

    public function test_thin_global_bbox_is_422_by_span_even_with_a_small_area(): void
    {
        // Área 360 × 0.01 = 3.6 (bajo el tope de 4) pero span 360 (sobre el de 2):
        // el tope de span tiene que morder por sí solo.
        $this->getJson($this->mapUrl('-180,-0.005,180,0.005'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'El área visible es demasiado grande; acerca el mapa.');
    }

    public function test_bbox_at_both_caps_is_accepted(): void
    {
        // Área 2 × 2 = 4 y span 2: exactamente en ambos topes (el borde se acepta).
        $this->getJson($this->mapUrl('-1,-1,1,1'))
            ->assertOk();
    }

    public function test_overlong_bbox_is_422(): void
    {
        // Con forma válida (cuatro números) pero de más de 80 caracteres: el
        // error debe ser el de longitud, no el de formato.
        $overlong = '-123.'.str_repeat('1', 20)
            .',-90.'.str_repeat('1', 20)
            .',123.'.str_repeat('1', 20)
            .',89.'.str_repeat('1', 20);

        $this->getJson($this->mapUrl($overlong))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'El bbox es demasiado largo.');
    }

    public function test_bbox_with_sql_metacharacters_is_422_and_the_table_survives(): void
    {
        $this->getJson($this->mapUrl('1);DROP TABLE outages;--'))
            ->assertStatus(422)
            ->assertJsonValidationErrors('bbox')
            ->assertJsonPath('errors.bbox.0', 'El bbox debe tener el formato minLng,minLat,maxLng,maxLat.');

        $this->assertTrue(Schema::hasTable('outages'));
        $this->assertDatabaseCount('outages', 1);
    }
}
