<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_login_redirects_home_case_insensitive(): void
    {
        $user = User::factory()->create(['email' => 'ana@example.com', 'password' => 'Secreta123']);

        $this->post('/login', ['email' => 'ANA@Example.COM', 'password' => 'Secreta123'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs($user);
    }

    public function test_unknown_email_and_wrong_password_give_same_error(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'Secreta123']);

        // The same assertions for both, so the response cannot reveal which emails exist.
        foreach (['nobody@example.com', 'ana@example.com'] as $email) {
            $this->from('/login')
                ->post('/login', ['email' => $email, 'password' => 'incorrecta'])
                ->assertRedirect('/login')
                ->assertSessionHasErrors(['email' => 'Las credenciales no coinciden con nuestros registros.'])
                ->assertSessionDoesntHaveErrors(['password']);

            $this->assertGuest();
        }
    }

    public function test_seeded_demo_user_can_login(): void
    {
        $this->seed();

        $this->post('/login', ['email' => 'test@example.com', 'password' => 'password'])
            ->assertRedirect('/');

        $this->assertAuthenticatedAs(User::where('email', 'test@example.com')->firstOrFail());
    }

    public function test_login_requires_fields(): void
    {
        $this->from('/login')
            ->post('/login', ['email' => '', 'password' => ''])
            ->assertRedirect('/login')
            ->assertSessionHasErrors([
                'email' => 'El campo correo electrónico es obligatorio.',
                'password' => 'El campo contraseña es obligatorio.',
            ]);

        $this->assertGuest();
    }
}
