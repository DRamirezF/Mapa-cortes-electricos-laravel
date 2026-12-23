<?php

declare(strict_types=1);

namespace Tests\Feature\Map;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PublicMapTest extends TestCase
{
    use ReadsMapConfig;

    /** PM-01: /map is a public GET route with a name, and renders its view. */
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

    /** PM-02: the navbar marks the current page and only that one. */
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

    /** PM-08: the tab titles follow D73. */
    public function test_the_tab_titles_follow_the_convention(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('<title>'.config('app.name').'</title>', false);

        $this->get('/mapa')
            ->assertOk()
            ->assertSee('<title>Map · '.config('app.name').'</title>', false);
    }

    /** PM-09: the map declares its height by class, never by inline style. */
    public function test_the_maps_declare_their_height_with_classes(): void
    {
        $pages = ['/' => 'h-80 md:h-96', '/mapa' => 'h-[60dvh]'];

        foreach ($pages as $uri => $class) {
            $response = $this->get($uri)->assertOk();

            $response->assertSee($class, false);
            $this->assertStringNotContainsString('style="height', $response->getContent());
        }
    }

    /** PM-10: accessible regions of the panel (live counter, hidden list, noscript). */
    public function test_the_map_panel_exposes_the_accessible_status_regions(): void
    {
        $response = $this->get('/mapa')->assertOk();

        $response
            ->assertSee('aria-label="Power outage map"', false)
            ->assertSee('<noscript>', false)
            ->assertSee('data-map-list-section', false);

        $html = $response->getContent();

        $this->assertMatchesRegularExpression('/data-map-counter[^>]*role="status"/', $html);
        $this->assertMatchesRegularExpression('/data-map-counter[^>]*aria-live="polite"/', $html);
        $this->assertMatchesRegularExpression('/data-map-counter[^>]*aria-atomic="true"/', $html);
        $this->assertStringContainsString('data-map-list-section hidden', $html);
    }

    /** PM-03: the landing page has a hero, numbered steps and the public map. */
    public function test_the_home_shows_the_hero_the_steps_and_the_public_map(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertViewIs('welcome')
            ->assertSee('How it works')
            ->assertSeeInOrder(['01', '02', '03'])
            ->assertSee('Check active outages')
            ->assertSee('data-map="public"', false)
            ->assertSee('aria-label="Power outage map"', false)
            ->assertSee('<noscript>', false)
            ->assertSee('need JavaScript')
            ->assertDontSee('flex flex-col justify-center');
    }

    /** PM-11: the landing page links to the full map page. */
    public function test_the_home_links_to_the_full_map_page(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '/<a href="'.preg_quote(url('/mapa'), '/').'"[^>]*>\s*View the full map/',
            $html,
        );
    }

    /** PM-04: the polling interval comes from config on both pages (L200). */
    public function test_the_polling_interval_comes_from_configuration_on_both_pages(): void
    {
        config(['map.poll_interval' => 97]);

        foreach (['/', '/mapa'] as $uri) {
            $config = $this->mapConfig($this->get($uri)->assertOk()->getContent());

            $this->assertSame(97, $config['interval'], $uri);
        }
    }

    /** PM-05: public pages do not leak user data or Livewire state. */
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

    /** PM-06: the M10 views and scripts do not emit raw HTML (S02). */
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
            // The guard checks CODE, not prose: a comment that
            // warns «never innerHTML» must not make the test fail (F22).
            $source = (string) file_get_contents($script);
            $source = (string) preg_replace('~/\*.*?\*/~s', '', $source);
            $source = (string) preg_replace('~^\s*//.*$~m', '', $source);

            foreach (['innerHTML', 'insertAdjacentHTML', 'x-html'] as $needle) {
                $this->assertStringNotContainsString($needle, $source, basename($script));
            }
        }
    }

    /** PM-07: the map endpoint is injected depending on whether the API route exists (D87). */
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
