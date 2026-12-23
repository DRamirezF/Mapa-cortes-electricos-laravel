<?php

declare(strict_types=1);

namespace Tests\Feature\Map;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PublicMapTest extends TestCase
{
    use ReadsMapConfig;

    /** PM-01: /mapa es una ruta pública GET con nombre y renderiza su vista. */
    public function test_the_map_page_is_a_named_public_get_route(): void
    {
        $route = Route::getRoutes()->getByName('outages.map');

        $this->assertNotNull($route);
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertSame('mapa', $route->uri());
        $this->assertEmpty(array_filter(
            $route->gatherMiddleware(),
            static fn (string $middleware): bool => str_starts_with($middleware, 'auth'),
        ));

        $this->get('/mapa')->assertOk()->assertViewIs('outages.map');
    }

    /** PM-02: la navbar marca la página actual y solo ella. */
    public function test_the_navigation_marks_the_current_page(): void
    {
        $mapHref = preg_quote(url('/mapa'), '/');

        $mapPage = $this->get('/mapa')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<a href="'.$mapHref.'"[^>]*aria-current="page"/', $mapPage);

        $homeHref = preg_quote(url('/'), '/');

        $home = $this->get('/')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<a href="'.$homeHref.'"[^>]*aria-current="page"/', $home);
        $this->assertDoesNotMatchRegularExpression('/<a href="'.$mapHref.'"[^>]*aria-current="page"/', $home);
    }

    /** PM-08: los títulos de pestaña siguen D73. */
    public function test_the_tab_titles_follow_the_convention(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title>'.config('app.name').'</title>', false);

        $this->get('/mapa')
            ->assertOk()
            ->assertSee('<title>Mapa · '.config('app.name').'</title>', false);
    }

    /** PM-09: el mapa declara su altura por clase, nunca por style inline. */
    public function test_the_maps_declare_their_height_with_classes(): void
    {
        $pages = ['/' => 'h-80 md:h-96', '/mapa' => 'h-[60dvh]'];

        foreach ($pages as $uri => $class) {
            $response = $this->get($uri)->assertOk();

            $response->assertSee($class, false);
            $this->assertStringNotContainsString('style="height', $response->getContent());
        }
    }

    /** PM-10: regiones accesibles del panel (contador live, lista oculta, noscript). */
    public function test_the_map_panel_exposes_the_accessible_status_regions(): void
    {
        $response = $this->get('/mapa')->assertOk();

        $response
            ->assertSee('aria-label="Mapa de cortes eléctricos"', false)
            ->assertSee('<noscript>', false)
            ->assertSee('data-map-list-section', false);

        $html = $response->getContent();

        $this->assertMatchesRegularExpression('/data-map-counter[^>]*role="status"/', $html);
        $this->assertMatchesRegularExpression('/data-map-counter[^>]*aria-live="polite"/', $html);
        $this->assertMatchesRegularExpression('/data-map-counter[^>]*aria-atomic="true"/', $html);
        $this->assertStringContainsString('data-map-list-section hidden', $html);
    }

    /** PM-03: la portada tiene hero, pasos numerados y mapa público. */
    public function test_the_home_shows_the_hero_the_steps_and_the_public_map(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertViewIs('welcome')
            ->assertSee('Cómo funciona')
            ->assertSeeInOrder(['01', '02', '03'])
            ->assertSee('Mira los cortes activos')
            ->assertSee('data-map="public"', false)
            ->assertSee('aria-label="Mapa de cortes eléctricos"', false)
            ->assertSee('<noscript>', false)
            ->assertSee('necesitan JavaScript')
            ->assertDontSee('flex flex-col justify-center');
    }

    /** PM-11: la portada enlaza a la página completa del mapa. */
    public function test_the_home_links_to_the_full_map_page(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<a href="'.preg_quote(url('/mapa'), '/').'"[^>]*>\s*Ver el mapa completo/',
            $html,
        );
    }

    /** PM-04: el intervalo de polling sale de configuración en ambas páginas (L200). */
    public function test_the_polling_interval_comes_from_configuration_on_both_pages(): void
    {
        config(['map.poll_interval' => 97]);

        foreach (['/', '/mapa'] as $uri) {
            $config = $this->mapConfig($this->get($uri)->assertOk()->getContent());

            $this->assertSame(97, $config['interval'], $uri);
        }
    }

    /** PM-05: las páginas públicas no filtran datos del usuario ni estado de Livewire. */
    public function test_the_public_pages_do_not_leak_user_data(): void
    {
        $user = User::factory()->make([
            'name' => 'Ana Pérez',
            'email' => 'ana.perez@example.com',
        ]);

        foreach (['/', '/mapa'] as $uri) {
            $this->actingAs($user)
                ->get($uri)
                ->assertOk()
                ->assertDontSee('Ana Pérez')
                ->assertDontSee('ana.perez@example.com')
                ->assertDontSee('user_id')
                ->assertDontSee('wire:snapshot', false);
        }
    }

    /** PM-06: las vistas y scripts de M10 no emiten HTML crudo (S02). */
    public function test_the_map_views_and_scripts_do_not_emit_raw_html(): void
    {
        $views = [
            'welcome.blade.php',
            'outages/map.blade.php',
            'components/map.blade.php',
            'components/map-panel.blade.php',
        ];

        foreach ($views as $view) {
            $source = (string) file_get_contents(resource_path('views/'.$view));

            $this->assertStringNotContainsString('{!!', $source, $view);
            $this->assertStringNotContainsString('x-html', $source, $view);
        }

        $scripts = array_merge(
            glob(resource_path('js/*.js')) ?: [],
            glob(resource_path('js/*/*.js')) ?: [],
        );

        foreach ($scripts as $script) {
            // La guarda es sobre CÓDIGO, no sobre prosa: un comentario que
            // advierte «nunca innerHTML» no debe hacer fallar el test (F22).
            $source = (string) file_get_contents($script);
            $source = (string) preg_replace('~/\*.*?\*/~s', '', $source);
            $source = (string) preg_replace('~^\s*//.*$~m', '', $source);

            foreach (['innerHTML', 'insertAdjacentHTML', 'x-html'] as $needle) {
                $this->assertStringNotContainsString($needle, $source, basename($script));
            }
        }
    }

    /** PM-07: el endpoint del mapa se inyecta según exista la ruta de la API (D87). */
    public function test_the_map_endpoint_is_injected_only_when_the_api_route_exists(): void
    {
        $expected = Route::has('api.v1.outages.index')
            ? route('api.v1.outages.index')
            : null;

        $this->assertSame(
            $expected,
            $this->mapConfig($this->get('/mapa')->assertOk()->getContent())['endpoint'],
        );
    }
}
