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
}
