<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_and_back(): void
    {
        // Temporary route: the app has no private page yet.
        Route::middleware(['web', 'auth'])->get('/_protected', fn () => 'protected');
        $user = User::factory()->create(['password' => 'Secreta123']);

        $this->get('/_protected')->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'Secreta123'])
            ->assertRedirect('/_protected');

        $this->assertAuthenticatedAs($user);
    }

    #[DataProvider('guestOnlyPages')]
    public function test_authenticated_is_redirected_from_login_and_register(string $uri): void
    {
        $this->actingAs(User::factory()->create())
            ->get($uri)
            ->assertRedirect('/');
    }

    public static function guestOnlyPages(): array
    {
        return [
            'login' => ['/login'],
            'register' => ['/register'],
        ];
    }
}
