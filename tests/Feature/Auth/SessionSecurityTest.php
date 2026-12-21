<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SessionSecurityTest extends TestCase
{
    use AuthPayloads;
    use RefreshDatabase;

    public function test_session_id_changes_on_login(): void
    {
        // The test client does not send cookies back on its own: send the id
        // explicitly and check it was used, or "the id changed" would always pass.
        $sessionId = Str::random(40);
        $this->withCookie(config('session.cookie'), $sessionId);

        $this->get('/');
        $this->assertSame($sessionId, session()->getId());

        User::factory()->create(['email' => 'ana@example.com', 'password' => 'Secreta123']);
        $this->post('/login', ['email' => 'ana@example.com', 'password' => 'Secreta123'])
            ->assertRedirect('/');

        $this->assertAuthenticated();
        $this->assertNotSame($sessionId, session()->getId());
    }

    public function test_session_id_changes_on_register(): void
    {
        $sessionId = Str::random(40);
        $this->withCookie(config('session.cookie'), $sessionId);

        $this->get('/');
        $this->assertSame($sessionId, session()->getId());

        $this->post('/register', $this->validRegistration())->assertRedirect('/');

        $this->assertAuthenticated();
        $this->assertNotSame($sessionId, session()->getId());
    }

    public function test_session_cookie_flags(): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'Secreta123']);

        $response = $this->post('/login', ['email' => 'ana@example.com', 'password' => 'Secreta123']);

        $cookie = collect($response->headers->getCookies())
            ->first(fn ($cookie): bool => $cookie->getName() === config('session.cookie'));

        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    /**
     * @return array<string, array{string, array<string, string>}>
     */
    public static function externalRedirectProvider(): array
    {
        return [
            'query string on login' => [
                '/login?redirect=https://evil.test',
                ['email' => 'ana@example.com', 'password' => 'Secreta123'],
            ],
            'body on login' => [
                '/login',
                ['email' => 'ana@example.com', 'password' => 'Secreta123', 'redirect' => '//evil.test'],
            ],
            'body on register' => [
                '/register',
                [
                    'name' => 'Nueva Persona',
                    'email' => 'nueva@example.com',
                    'password' => 'Secreta123',
                    'password_confirmation' => 'Secreta123',
                    'redirect' => '//evil.test',
                ],
            ],
        ];
    }

    /**
     * @param  array<string, string>  $payload
     */
    #[DataProvider('externalRedirectProvider')]
    public function test_external_redirect_is_ignored(string $uri, array $payload): void
    {
        User::factory()->create(['email' => 'ana@example.com', 'password' => 'Secreta123']);

        $response = $this->post($uri, $payload);

        // The only accepted destination is the app's own home.
        $response->assertRedirect('/');
        $this->assertStringNotContainsString('evil.test', (string) $response->headers->get('Location'));
    }
}
