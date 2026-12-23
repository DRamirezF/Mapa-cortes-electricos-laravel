<?php

declare(strict_types=1);

namespace Tests\Feature\Map;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class PublicMapTest extends TestCase
{
    /** PM-01: /mapa es una ruta pública GET con nombre y renderiza su vista. */
    public function test_the_map_page_is_a_named_public_get_route(): void
    {
        $route = Route::getRoutes()->getByName('outages.map');

        $this->assertNotNull($route);
        $this->assertSame(['GET', 'HEAD'], $route->methods());
        $this->assertSame('mapa', $route->uri());
        $this->assertNotContains('auth', $route->gatherMiddleware());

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
    public function test_the_map_declares_its_height_with_classes(): void
    {
        $pages = ['/' => 'h-80', '/mapa' => 'h-[60dvh]'];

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
            ->assertSee('data-map="public"', false)
            ->assertSee('aria-label="Mapa de cortes eléctricos"', false)
            ->assertSee('<noscript>', false)
            ->assertSee('necesitan JavaScript');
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
}
