<?php

declare(strict_types=1);

namespace Tests\Feature\Map;

use Illuminate\View\ViewException;
use InvalidArgumentException;
use Tests\TestCase;

class MapComponentTest extends TestCase
{
    use ReadsMapConfig;

    /** MAP-01: the container is isolated from the morph and exposed to the JS boot. */
    public function test_map_component_renders_an_isolated_container(): void
    {
        $html = (string) $this->blade('<x-map />');

        $this->assertStringContainsString('wire:ignore', $html);
        $this->assertStringContainsString('data-map="public"', $html);
        $this->assertStringContainsString('rounded-[var(--radius)]', $html);
        $this->assertStringContainsString('border border-border', $html);
    }

    /** MAP-02: the config reaches the browser complete and parseable. */
    public function test_map_config_payload_is_decodable_and_contains_the_expected_keys(): void
    {
        $config = $this->mapConfig((string) $this->blade('<x-map />'));

        $this->assertSame(config('map.tile_url'), $config['tileUrl']);
        $this->assertSame(config('map.attribution'), $config['attribution']);
        $this->assertSame(config('map.poll_interval'), $config['interval']);
        $this->assertSame(config('map.default_zoom'), $config['zoom']);
        $this->assertSame([config('map.default_lat'), config('map.default_lng')], $config['center']);
    }

    /** MAP-03: the values come from config(); there are no tile literals in the view. */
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

    /** MAP-04: the payload is escaped before it is injected into the HTML. */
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

    /** MAP-05: the public endpoint comes from the route, the prop, or nothing. */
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

    /** MAP-06: picker mode carries no endpoint or user data. */
    public function test_picker_mode_omits_the_endpoint_and_user_data(): void
    {
        $html = (string) $this->blade('<x-map mode="picker" />');
        $config = $this->mapConfig($html);

        $this->assertArrayNotHasKey('endpoint', $config);
        $this->assertArrayNotHasKey('user_id', $config);
        $this->assertArrayNotHasKey('email', $config);
        $this->assertArrayNotHasKey('name', $config);
        $this->assertStringNotContainsString('user_id', $html);
        // The picker keeps the interactive accessible text.
        $this->assertStringContainsString('Use the keyboard or the mouse', $html);
    }

    /** MAP-06b (D149): preview mode exposes the initial point and radius. */
    public function test_the_preview_mode_exposes_the_initial_point_and_radius(): void
    {
        $html = (string) $this->blade('<x-map mode="preview" :lat="-34.6037" :lng="-58.3816" :radiusKm="5" />');
        $config = $this->mapConfig($html);

        $this->assertStringContainsString('data-map="preview"', $html);
        $this->assertArrayHasKey('initial', $config);
        $this->assertSame(-34.6037, $config['initial']['lat']);
        $this->assertSame(-58.3816, $config['initial']['lng']);
        $this->assertEqualsWithDelta(5.0, $config['initial']['radiusKm'], 0.0001);
        // The preview does not query the endpoint or carry outage data.
        $this->assertArrayNotHasKey('endpoint', $config);
        $this->assertArrayNotHasKey('id', $config);
        // The accessible text describes a read-only map (D177).
        $this->assertStringContainsString('Read-only map', $html);
        $this->assertStringNotContainsString('Use the keyboard or the mouse', $html);
    }

    /** MAP-06d: the preview does not register the picker's selection click. */
    public function test_the_preview_mode_does_not_wire_the_picker_click(): void
    {
        $source = (string) file_get_contents(resource_path('js/map/outage-map.js'));

        // Contract: the ONLY click handler of the adapter lives inside the guard
        // `options.mode === 'picker'`; in preview none is registered. The
        // regex tolerates reformatting (spaces), not a contract change.
        $this->assertSame(1, substr_count($source, "map.on('click'"));
        $this->assertMatchesRegularExpression(
            "/if\s*\(\s*options\.mode\s*===\s*'picker'\s*\)\s*\{\s*map\.on\('click'/",
            $source,
        );
    }

    /**
     * MAP-12 (D177): in preview the pin is decorative. Without a browser (D85)
     * the source contract is fixed: dragging is derived from the mode, and `dragend`
     * (the only emitter of `map:point-selected` from the pin) is only hooked up
     * when the pin is draggable.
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

    /** MAP-06c: preview without a point or radius fails closed, like the mode. */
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
            $this->assertStringContainsString('The preview mode requires numeric lat, lng and radiusKm', $root->getMessage());
        }
    }

    /** MAP-07: the rendered HTML does not leak PII. */
    public function test_map_html_does_not_leak_personal_data(): void
    {
        $html = (string) $this->blade('<x-map />');

        $this->assertStringNotContainsString('user_id', $html);
        $this->assertStringNotContainsString('@example.com', $html);
        $this->assertStringNotContainsString('password', $html);
    }

    /** MAP-08: an unknown mode fails closed. */
    public function test_map_component_rejects_an_unknown_mode(): void
    {
        try {
            $this->blade('<x-map mode="bogus" />');
            $this->fail('The map component accepted an unknown mode.');
        } catch (ViewException $exception) {
            // Blade wraps the original exception in a ViewException for each
            // view it goes through; the root cause is the one that defines the contract.
            $root = $exception;

            while ($root->getPrevious() !== null) {
                $root = $root->getPrevious();
            }

            $this->assertInstanceOf(InvalidArgumentException::class, $root);
            $this->assertStringContainsString('Invalid map mode: bogus', $root->getMessage());
        }
    }

    /** MAP-09: height is controlled by a Tailwind class, never by inline style. */
    public function test_map_component_merges_height_classes_without_inline_style(): void
    {
        $html = (string) $this->blade('<x-map class="h-96" />');

        $this->assertStringContainsString('h-96', $html);
        $this->assertStringContainsString('relative w-full min-h-64', $html);
        $this->assertStringNotContainsString('style="height', $html);
    }

    /** MAP-10: the view does not insert raw HTML or inline scripts. */
    public function test_map_view_has_no_raw_html_output_or_inline_scripts(): void
    {
        $source = (string) file_get_contents(resource_path('views/components/map.blade.php'));

        $this->assertStringNotContainsString('{!!', $source);
        $this->assertStringNotContainsString('<script', $source);
    }

    /**
     * MAP-11 (REQ-02/REQ-03, D147): the adapter owns the command contract.
     * Commands. UI → adapter commands exist and EACH listener is cleaned up
     * with the adapter's AbortController (not with a loose cleanup): it
     * requires the signal inside each command's listener, not in any
     * listener in the file.
     */
    public function test_the_adapter_owns_the_map_command_contract(): void
    {
        $source = (string) file_get_contents(resource_path('js/map/outage-map.js'));

        foreach (['map:set-point', 'map:set-radius'] as $command) {
            $start = strpos($source, "element.addEventListener('{$command}'");

            $this->assertNotFalse($start, "The {$command} listener is missing.");

            // The listener block ends where the next one begins, so it cannot borrow
            // another listener's signal. It is located by position, without depending on
            // the exact file format.
            $next = strpos($source, 'element.addEventListener(', $start + 1);
            $block = substr($source, $start, ($next === false ? strlen($source) : $next) - $start);

            $this->assertStringContainsString(
                '{ signal: controller.signal }',
                $block,
                "The {$command} listener does not use the adapter AbortController.",
            );
        }
    }

    /** MAP-12: within a window the map does not repeat the frame, but keeps the box. */
    public function test_flush_map_drops_the_frame_but_keeps_the_box(): void
    {
        $html = (string) $this->blade('<x-map flush class="h-96" />');

        $this->assertStringNotContainsString('border border-border', $html);
        $this->assertStringNotContainsString('rounded-[var(--radius)]', $html);
        $this->assertStringContainsString('relative w-full min-h-64', $html);
        $this->assertStringContainsString('h-96', $html);
    }

    /**
     * MAP-13: the outages layer is a FeatureGroup.
     *
     * `fitToOutages()` calls `outagesLayer.getBounds()`, which exists in
     * `L.featureGroup()` but NOT in `L.layerGroup()`. Without a JS runner (D85) the
     * guard is on the source; the real error was `getBounds is not a function`.
     */
    public function test_the_outages_layer_is_a_feature_group(): void
    {
        $source = (string) file_get_contents(resource_path('js/map/outage-map.js'));

        $this->assertStringContainsString('const outagesLayer = L.featureGroup()', $source);
        $this->assertStringNotContainsString('const outagesLayer = L.layerGroup()', $source);
    }
}
