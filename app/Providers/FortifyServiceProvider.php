<?php

declare(strict_types=1);

namespace App\Providers;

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
}
