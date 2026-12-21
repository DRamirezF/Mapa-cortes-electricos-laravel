<?php

declare(strict_types=1);

namespace App\Providers;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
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
    }
}
