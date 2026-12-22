<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Outage;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data for the README credentials (D104). It runs only outside
 * production, so the factories (and Faker) are available.
 */
final class DemoOutagesSeeder extends Seeder
{
    public function run(): void
    {
        // DatabaseSeeder already checks the environment, but running this
        // seeder directly (db:seed --class=...) must not create a user with a
        // public password in production.
        if (! app()->environment('local', 'testing')) {
            return;
        }

        $user = User::firstOrCreate(
            ['email' => 'demo@example.com'],
            ['name' => 'Usuario demo', 'password' => 'password'],
        );

        if (Outage::where('user_id', $user->id)->exists()) {
            return;
        }

        Outage::factory()->for($user)->active()->create([
            'lat' => -34.6037,
            'lng' => -58.3816,
            'radius_m' => 3000,
            'description' => 'Corte en el centro',
        ]);

        Outage::factory()->for($user)->untilClosed()->create([
            'lat' => -34.6158,
            'lng' => -58.4333,
            'radius_m' => 8000,
            'description' => 'Zona sin luz hasta que se restablezca',
        ]);

        Outage::factory()->for($user)->closed()->create([
            'lat' => -34.5875,
            'lng' => -58.4200,
            'radius_m' => 1500,
            'description' => 'Ya se restableció el servicio',
        ]);
    }
}
