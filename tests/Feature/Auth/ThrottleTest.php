<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ThrottleTest extends TestCase
{
    use AuthPayloads;
    use RefreshDatabase;

    private const MAX_ATTEMPTS = 5;

    public function test_login_sixth_attempt_is_429(): void
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            // A different email each time: the counter is keyed by IP, not email (D61).
            $this->from('/login')
                ->post('/login', ['email' => "user{$attempt}@example.com", 'password' => 'incorrecta'])
                ->assertRedirect('/login')
                ->assertSessionHasErrors('email');
        }

        $response = $this->post('/login', ['email' => 'user6@example.com', 'password' => 'incorrecta'])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertSee('Demasiadas solicitudes');

        // La cuenta atrás arranca con los segundos de la cabecera Retry-After.
        $html = (string) $response->getContent();

        $this->assertStringContainsString('data-countdown="'.$response->headers->get('Retry-After').'"', $html);

        preg_match('/data-countdown-target="([^"]*)"/', $html, $target);

        $this->assertNotEmpty($target, 'Falta el destino de la cuenta atrás.');
        $this->assertStringStartsWith(url('/'), $target[1]);
    }

    public function test_429_countdown_returns_to_the_previous_internal_page(): void
    {
        $this->from('/login');

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->post('/login', ['email' => "user{$attempt}@example.com", 'password' => 'incorrecta']);
        }

        $response = $this->post('/login', ['email' => 'user6@example.com', 'password' => 'incorrecta'])
            ->assertStatus(429);

        preg_match('/data-countdown-target="([^"]*)"/', (string) $response->getContent(), $target);

        $this->assertSame(url('/login'), $target[1]);
    }

    public function test_429_countdown_falls_back_to_home_for_external_referers(): void
    {
        $this->from('https://evil.example.com');

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->post('/login', ['email' => "user{$attempt}@example.com", 'password' => 'incorrecta']);
        }

        $response = $this->post('/login', ['email' => 'user6@example.com', 'password' => 'incorrecta'])
            ->assertStatus(429);

        preg_match('/data-countdown-target="([^"]*)"/', (string) $response->getContent(), $target);

        $this->assertSame(url('/'), $target[1]);
    }

    public function test_429_countdown_rejects_referers_that_merely_start_like_the_app(): void
    {
        // Empiezan por la URL de la app pero el navegador los lee como otro host:
        // el filtro no puede conformarse con el prefijo de texto.
        $deceptiveReferers = [
            url('/').'.evil.example.com/phish',
            url('/').'@evil.example.com/',
        ];

        foreach ($deceptiveReferers as $referer) {
            $this->from($referer);

            for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
                $this->post('/login', ['email' => "user{$attempt}@example.com", 'password' => 'incorrecta']);
            }

            $response = $this->post('/login', ['email' => 'user6@example.com', 'password' => 'incorrecta'])
                ->assertStatus(429);

            preg_match('/data-countdown-target="([^"]*)"/', (string) $response->getContent(), $target);

            $this->assertSame(url('/'), $target[1], "El referer «{$referer}» no debe ser el destino.");
        }
    }

    public function test_login_sixth_valid_attempt_is_blocked(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'Secreta123']);

        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->from('/login')
                ->post('/login', ['email' => 'ana@example.com', 'password' => 'incorrecta'])
                ->assertRedirect('/login');
        }

        $this->post('/login', ['email' => 'ana@example.com', 'password' => 'Secreta123'])
            ->assertStatus(429);

        $this->assertGuest();
    }

    public function test_register_sixth_attempt_is_429(): void
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->from('/register')
                ->post('/register', ['name' => 'Ana Pérez'])
                ->assertRedirect('/register')
                ->assertSessionHasErrors(['email', 'password']);
        }

        $this->post('/register', ['name' => 'Ana Pérez'])
            ->assertStatus(429)
            ->assertSee('Demasiadas solicitudes');
    }

    public function test_register_sixth_valid_attempt_is_blocked(): void
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->from('/register')
                ->post('/register', $this->validRegistration([
                    'password' => 'corta',
                    'password_confirmation' => 'corta',
                ]))
                ->assertRedirect('/register');
        }

        $this->post('/register', $this->validRegistration())
            ->assertStatus(429);

        $this->assertDatabaseCount('users', 0);
        $this->assertGuest();
    }

    public function test_forged_forwarded_for_does_not_bypass_limit(): void
    {
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->from('/login')
                ->withHeader('X-Forwarded-For', "10.0.0.{$attempt}")
                ->post('/login', ['email' => "user{$attempt}@example.com", 'password' => 'incorrecta'])
                ->assertRedirect('/login');
        }

        $this->withHeader('X-Forwarded-For', '10.0.0.6')
            ->post('/login', ['email' => 'user6@example.com', 'password' => 'incorrecta'])
            ->assertStatus(429);
    }

    public function test_login_and_register_limits_are_independent(): void
    {
        // Exhaust the login limit first.
        for ($attempt = 1; $attempt <= self::MAX_ATTEMPTS; $attempt++) {
            $this->post('/login', ['email' => "user{$attempt}@example.com", 'password' => 'incorrecta']);
        }
        $this->post('/login', ['email' => 'user6@example.com', 'password' => 'incorrecta'])
            ->assertStatus(429);

        // Registration has its own counter, so it still goes through.
        $this->post('/register', $this->validRegistration())
            ->assertRedirect('/');

        $this->assertDatabaseHas('users', ['email' => 'ana@example.com']);
    }
}
