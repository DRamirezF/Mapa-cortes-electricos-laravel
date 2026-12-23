<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Outage;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Demo data for the README credentials (D104). It runs only outside
 * production, so the factories (and Faker) are available.
 *
 * The points live around Valencia, Venezuela (the company's home), so the
 * public map opens with data where the product is used.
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

        $active = [
            ['lat' => 10.1620, 'lng' => -68.0077, 'radius_m' => 3000, 'description' => 'Corte en el centro de Valencia'],
            ['lat' => 10.1830, 'lng' => -68.0020, 'radius_m' => 1500, 'description' => 'Falla en el Prebo'],
            ['lat' => 10.2470, 'lng' => -68.0100, 'radius_m' => 8000, 'description' => 'Zona de Naguanagua afectada'],
            ['lat' => 10.2310, 'lng' => -68.0160, 'radius_m' => 5000, 'description' => 'San Diego sin servicio'],
            ['lat' => 10.1740, 'lng' => -67.9300, 'radius_m' => 4000, 'description' => 'Corte en Los Guayos'],
        ];

        foreach ($active as $attributes) {
            Outage::factory()->for($user)->active()->create($attributes);
        }

        Outage::factory()->for($user)->untilClosed()->create([
            'lat' => 10.2000,
            'lng' => -68.0000,
            'radius_m' => 7000,
            'description' => 'Valencia norte hasta que se restablezca',
        ]);

        Outage::factory()->for($user)->closed()->create([
            'lat' => 10.1500,
            'lng' => -68.0300,
            'radius_m' => 1200,
            'description' => 'Ya volvió la luz en San Vicente',
        ]);
    }
}
