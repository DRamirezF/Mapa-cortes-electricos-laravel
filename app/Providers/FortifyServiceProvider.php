<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    private const MAX_ATTEMPTS = 5;

    public function register(): void
    {
        // The auth routes live in routes/web.php. This has to run in register(),
        // before the package boots and adds its own.
        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        Fortify::createUsersUsing(CreateNewUser::class);

        // Fortify's GET routes render these instead of the package views.
        Fortify::loginView('auth.login');
        Fortify::registerView('auth.register');

        // One limiter per route, keyed only by IP (D61): changing the email does
        // not dodge the limit, and login and registration count separately.
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(self::MAX_ATTEMPTS)->by($request->ip()));
        RateLimiter::for('register', fn (Request $request): Limit => Limit::perMinute(self::MAX_ATTEMPTS)->by($request->ip()));
    }
}
