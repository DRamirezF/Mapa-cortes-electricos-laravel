<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // N+1 queries fail loudly outside production (OPTIMIZACION B1, D1).
        Model::preventLazyLoading(! $this->app->isProduction());

        // An attribute dropped by mass assignment is a bug, not a detail
        // (mitigación S05).
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Public map API (M06): per-IP limit, same pattern as login/register.
        // max(1, …) avoids a zero limit that would 429 every request.
        RateLimiter::for('map', fn (Request $request): Limit => Limit::perMinute(
            max(1, (int) config('map.throttle_per_minute', 60)),
        )->by($request->ip())->response(
            fn (Request $request, array $headers): JsonResponse => response()->json(
                ['message' => 'Demasiadas solicitudes. Intenta de nuevo en unos segundos.'],
                429,
                $headers, // forward the limiter headers: without them Retry-After is lost
            ),
        ));
    }
}
