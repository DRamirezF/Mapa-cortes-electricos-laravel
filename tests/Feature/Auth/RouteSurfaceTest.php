<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RouteSurfaceTest extends TestCase
{
    public function test_has_five_named_auth_routes_with_expected_middleware(): void
    {
        $expected = [
            'login' => [['GET', 'HEAD'], 'login', 'guest'],
            'login.store' => [['POST'], 'login', 'guest'],
            'register' => [['GET', 'HEAD'], 'register', 'guest'],
            'register.store' => [['POST'], 'register', 'guest'],
            'logout' => [['POST'], 'logout', 'auth'],
        ];

        foreach ($expected as $name => [$methods, $uri, $middleware]) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Route [{$name}] is missing.");
            $this->assertSame($methods, $route->methods(), $name);
            $this->assertSame($uri, $route->uri(), $name);
            // "Contains" instead of "equals": later packages add throttle middleware.
            $this->assertContains($middleware, $route->gatherMiddleware(), $name);
        }

        $this->get('/logout')->assertMethodNotAllowed();
    }

    public function test_no_extra_auth_routes(): void
    {
        $uris = array_map(
            fn (LaravelRoute $route): string => $route->uri(),
            Route::getRoutes()->getRoutes(),
        );
        $forbidden = [
            'passkey', 'two-factor', 'confirm', 'forgot-password', 'reset-password',
            'verify', 'verification', 'user/',
        ];

        // Proves the route list was really loaded before checking what is absent.
        $this->assertContains('login', $uris);

        foreach ($forbidden as $fragment) {
            $matches = array_filter($uris, fn (string $uri): bool => str_contains($uri, $fragment));

            $this->assertSame([], array_values($matches), "Unexpected route containing [{$fragment}].");
        }

        $this->get('/forgot-password')->assertNotFound();
    }
}
