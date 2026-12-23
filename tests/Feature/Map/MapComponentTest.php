<?php

declare(strict_types=1);

namespace Tests\Feature\Map;

use Illuminate\View\ViewException;
use InvalidArgumentException;
use Tests\TestCase;

class MapComponentTest extends TestCase
{
    use ReadsMapConfig;

    /** MAP-01: el contenedor queda aislado del morph y expuesto al boot JS. */
    public function test_map_component_renders_an_isolated_container(): void
    {
        $html = (string) $this->blade('<x-map />');

        $this->assertStringContainsString('wire:ignore', $html);
        $this->assertStringContainsString('data-map="public"', $html);
        $this->assertStringContainsString('rounded-[var(--radius)]', $html);
        $this->assertStringContainsString('border border-border', $html);
    }

    /** MAP-02: la config llega completa y parseable al navegador. */
    public function test_map_config_payload_is_decodable_and_contains_the_expected_keys(): void
    {
        $config = $this->mapConfig((string) $this->blade('<x-map />'));

        $this->assertSame(config('map.tile_url'), $config['tileUrl']);
        $this->assertSame(config('map.attribution'), $config['attribution']);
        $this->assertSame(config('map.poll_interval'), $config['interval']);
        $this->assertSame(config('map.default_zoom'), $config['zoom']);
        $this->assertSame([config('map.default_lat'), config('map.default_lng')], $config['center']);
    }

    /** MAP-03: los valores salen de config(), no hay literales de teselas en la vista. */
    public function test_map_config_values_come_from_configuration(): void
    {
        $defaultHtml = (string) $this->blade('<x-map />');

        config(['map.tile_url' => 'https://example.test/{z}/{x}/{y}.png']);

        $configuredHtml = (string) $this->blade('<x-map />');

        $this->assertNotSame($defaultHtml, $configuredHtml);
        $this->assertSame(
            'https://example.test/{z}/{x}/{y}.png',
            $this->mapConfig($configuredHtml)['tileUrl'],
        );

        $source = (string) file_get_contents(resource_path('views/components/map.blade.php'));

        $this->assertStringNotContainsString('tile.openstreetmap.org', $source);
    }

    /** MAP-04: el payload se escapa antes de inyectarlo en el HTML. */
    public function test_map_config_payload_is_escaped_when_injected_into_html(): void
    {
        config(['map.attribution' => '</script><script>alert(1)</script>']);

        $html = (string) $this->blade('<x-map />');

        $this->assertStringNotContainsString('</script>', $html);
        $this->assertStringContainsString('alert(1)', $html);
        $this->assertSame(
            '</script><script>alert(1)</script>',
            $this->mapConfig($html)['attribution'],
        );
    }

    /** MAP-05: el endpoint público viene de la ruta, del prop o de ninguno. */
    public function test_public_mode_resolves_the_endpoint_from_the_route_or_the_prop(): void
    {
        $this->assertSame(
            route('api.v1.outages.index'),
            $this->mapConfig((string) $this->blade('<x-map />'))['endpoint'],
        );
        $this->assertSame(
            'https://example.test/custom-endpoint',
            $this->mapConfig((string) $this->blade('<x-map endpoint="https://example.test/custom-endpoint" />'))['endpoint'],
        );
    }

    /** MAP-06: el modo picker no arrastra endpoint ni datos de usuario. */
    public function test_picker_mode_omits_the_endpoint_and_user_data(): void
    {
        $html = (string) $this->blade('<x-map mode="picker" />');
        $config = $this->mapConfig($html);

        $this->assertArrayNotHasKey('endpoint', $config);
        $this->assertArrayNotHasKey('user_id', $config);
        $this->assertArrayNotHasKey('email', $config);
        $this->assertArrayNotHasKey('name', $config);
        $this->assertStringNotContainsString('user_id', $html);
        // El picker conserva el texto accesible interactivo.
        $this->assertStringContainsString('Usa el teclado o el mouse', $html);
    }

    /** MAP-06b (D149): el modo preview expone el punto y el radio iniciales. */
    public function test_the_preview_mode_exposes_the_initial_point_and_radius(): void
    {
        $html = (string) $this->blade('<x-map mode="preview" :lat="-34.6037" :lng="-58.3816" :radiusKm="5" />');
        $config = $this->mapConfig($html);

        $this->assertStringContainsString('data-map="preview"', $html);
        $this->assertArrayHasKey('initial', $config);
        $this->assertSame(-34.6037, $config['initial']['lat']);
        $this->assertSame(-58.3816, $config['initial']['lng']);
        $this->assertEqualsWithDelta(5.0, $config['initial']['radiusKm'], 0.0001);
        // El preview no consulta el endpoint ni arrastra datos del corte.
        $this->assertArrayNotHasKey('endpoint', $config);
        $this->assertArrayNotHasKey('id', $config);
        // El texto accesible describe un mapa de solo lectura (D177).
        $this->assertStringContainsString('Mapa de solo lectura', $html);
        $this->assertStringNotContainsString('Usa el teclado o el mouse', $html);
    }

    /** MAP-06d: el preview no registra el clic de elección del picker. */
    public function test_the_preview_mode_does_not_wire_the_picker_click(): void
    {
        $source = (string) file_get_contents(resource_path('js/map/outage-map.js'));

        // Contrato: el ÚNICO handler de clic del adaptador vive dentro del guard
        // `options.mode === 'picker'`; en preview no se registra ninguno. La
        // regex tolera reformateo (espacios), no un cambio de contrato.
        $this->assertSame(1, substr_count($source, "map.on('click'"));
        $this->assertMatchesRegularExpression(
            "/if\s*\(\s*options\.mode\s*===\s*'picker'\s*\)\s*\{\s*map\.on\('click'/",
            $source,
        );
    }

    /**
     * MAP-12 (D177): en preview el pin es decorativo. Sin navegador (D85) se
     * fija el contrato de fuente: el arrastre se deriva del modo y `dragend`
     * (el único emisor de `map:point-selected` desde el pin) solo se engancha
     * cuando el pin es arrastrable.
     */
    public function test_the_preview_mode_pin_is_not_draggable(): void
    {
        $source = (string) file_get_contents(resource_path('js/map/outage-map.js'));

        $this->assertMatchesRegularExpression(
            "/const\s+draggable\s*=\s*options\.mode\s*===\s*'picker'\s*;/",
            $source,
        );
        $this->assertMatchesRegularExpression(
            '/L\.marker\(\s*selectedPoint\s*,\s*\{\s*draggable\s*,/',
            $source,
        );
        $this->assertMatchesRegularExpression(
            "/if\s*\(draggable\)\s*\{\s*pin\.on\('dragend'/",
            $source,
        );
    }

    /** MAP-06c: el preview sin punto ni radio falla cerrado, como el modo. */
    public function test_the_preview_mode_requires_the_initial_values(): void
    {
        try {
            $this->blade('<x-map mode="preview" />');
            $this->fail('The map component accepted a preview without initial values.');
        } catch (ViewException $exception) {
            $root = $exception;

            while ($root->getPrevious() !== null) {
                $root = $root->getPrevious();
            }

            $this->assertInstanceOf(InvalidArgumentException::class, $root);
            $this->assertStringContainsString('El modo preview requiere lat, lng y radiusKm', $root->getMessage());
        }
    }

    /** MAP-07: el HTML renderizado no filtra PII. */
    public function test_map_html_does_not_leak_personal_data(): void
    {
        $html = (string) $this->blade('<x-map />');

        $this->assertStringNotContainsString('user_id', $html);
        $this->assertStringNotContainsString('@example.com', $html);
        $this->assertStringNotContainsString('password', $html);
    }

    /** MAP-08: un modo desconocido falla cerrado. */
    public function test_map_component_rejects_an_unknown_mode(): void
    {
        try {
            $this->blade('<x-map mode="bogus" />');
            $this->fail('The map component accepted an unknown mode.');
        } catch (ViewException $exception) {
            // Blade envuelve la excepción original en una ViewException por cada
            // vista que atraviesa; la causa raíz es la que define el contrato.
            $root = $exception;

            while ($root->getPrevious() !== null) {
                $root = $root->getPrevious();
            }

            $this->assertInstanceOf(InvalidArgumentException::class, $root);
            $this->assertStringContainsString('Modo de mapa inválido: bogus', $root->getMessage());
        }
    }

    /** MAP-09: la altura se controla por clase Tailwind, nunca por style inline. */
    public function test_map_component_merges_height_classes_without_inline_style(): void
    {
        $html = (string) $this->blade('<x-map class="h-96" />');

        $this->assertStringContainsString('h-96', $html);
        $this->assertStringContainsString('relative w-full min-h-64', $html);
        $this->assertStringNotContainsString('style="height', $html);
    }

    /** MAP-10: la vista no inserta HTML crudo ni scripts inline. */
    public function test_map_view_has_no_raw_html_output_or_inline_scripts(): void
    {
        $source = (string) file_get_contents(resource_path('views/components/map.blade.php'));

        $this->assertStringNotContainsString('{!!', $source);
        $this->assertStringNotContainsString('<script', $source);
    }

    /**
     * MAP-11 (REQ-02/REQ-03, D147): el adaptador es el dueño del contrato de
     * comandos. Los comandos UI → adaptador existen y CADA listener se limpia
     * con el AbortController del adaptador (no con un cleanup suelto): se
     * exige el signal dentro del listener de cada comando, no en cualquier
     * listener del archivo.
     */
    public function test_the_adapter_owns_the_map_command_contract(): void
    {
        $source = (string) file_get_contents(resource_path('js/map/outage-map.js'));

        foreach (['map:set-point', 'map:set-radius'] as $command) {
            $start = strpos($source, "element.addEventListener('{$command}'");

            $this->assertNotFalse($start, "The {$command} listener is missing.");

            // El bloque del listener termina donde empieza el siguiente: así no
            // puede tomar prestado el signal de otro listener. Se busca por
            // posición, sin depender del formato exacto del archivo.
            $next = strpos($source, 'element.addEventListener(', $start + 1);
            $block = substr($source, $start, ($next === false ? strlen($source) : $next) - $start);

            $this->assertStringContainsString(
                '{ signal: controller.signal }',
                $block,
                "The {$command} listener does not use the adapter AbortController.",
            );
        }
    }

    /** MAP-12: dentro de una ventana el mapa no repite el marco, pero conserva la caja. */
    public function test_flush_map_drops_the_frame_but_keeps_the_box(): void
    {
        $html = (string) $this->blade('<x-map flush class="h-96" />');

        $this->assertStringNotContainsString('border border-border', $html);
        $this->assertStringNotContainsString('rounded-[var(--radius)]', $html);
        $this->assertStringContainsString('relative w-full min-h-64', $html);
        $this->assertStringContainsString('h-96', $html);
    }

    /**
     * MAP-13: la capa de cortes es un FeatureGroup.
     *
     * `fitToOutages()` llama a `outagesLayer.getBounds()`, que existe en
     * `L.featureGroup()` pero NO en `L.layerGroup()`. Sin runner JS (D85) la
     * guarda es sobre el fuente; el error real fue `getBounds is not a function`.
     */
    public function test_the_outages_layer_is_a_feature_group(): void
    {
        $source = (string) file_get_contents(resource_path('js/map/outage-map.js'));

        $this->assertStringContainsString('const outagesLayer = L.featureGroup()', $source);
        $this->assertStringNotContainsString('const outagesLayer = L.layerGroup()', $source);
    }
}
