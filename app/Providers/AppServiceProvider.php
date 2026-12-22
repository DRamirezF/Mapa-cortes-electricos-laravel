<?php

namespace App\Providers;

use Illuminate\Database\Eloquent\Model;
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
    }
}
