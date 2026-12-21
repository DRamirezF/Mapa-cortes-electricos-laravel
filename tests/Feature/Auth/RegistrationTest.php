<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use AuthPayloads;
    use RefreshDatabase;

    public function test_valid_registration_creates_authenticates_and_redirects(): void
    {
        $response = $this->post('/register', $this->validRegistration(['email' => 'Ana@Example.COM']));

        $response->assertRedirect('/');
        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame('Ana Pérez', $user->name);
        $this->assertSame('ana@example.com', $user->email);
        $this->assertNotSame('Secreta123', $user->password);
        $this->assertTrue(Hash::check('Secreta123', $user->password));
    }

    public function test_rejects_non_string_email(): void
    {
        $this->from('/register')
            ->post('/register', $this->validRegistration(['email' => ['a@example.com']]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email' => 'El campo correo electrónico debe ser texto.']);

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    public function test_rejects_registration_without_email(): void
    {
        $payload = $this->validRegistration();
        unset($payload['email']);

        $this->from('/register')
            ->post('/register', $payload)
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['email' => 'El campo correo electrónico es obligatorio.']);

        $this->assertGuest();
        $this->assertSame(0, User::count());
    }

    #[DataProvider('invalidRegistrations')]
    public function test_rejects_invalid_registration(array $overrides, array $expectedErrors): void
    {
        User::factory()->create(['email' => 'test@example.com']);

        $this->from('/register')
            ->post('/register', $this->validRegistration($overrides))
            ->assertRedirect('/register')
            ->assertSessionHasErrors($expectedErrors);

        $this->assertGuest();
        $this->assertSame(1, User::count());
    }

    public static function invalidRegistrations(): array
    {
        return [
            'duplicate email with other capitalization' => [
                ['email' => 'TEST@Example.com'],
                ['email' => 'El campo correo electrónico ya está registrado.'],
            ],
            'short password' => [
                ['password' => 'corta', 'password_confirmation' => 'corta'],
                ['password' => 'El campo contraseña debe tener al menos 8 caracteres.'],
            ],
            'unconfirmed password' => [
                ['password_confirmation' => 'Distinta123'],
                ['password' => 'La confirmación del campo contraseña no coincide.'],
            ],
            'empty fields' => [
                ['name' => '', 'email' => '', 'password' => '', 'password_confirmation' => ''],
                [
                    'name' => 'El campo nombre es obligatorio.',
                    'email' => 'El campo correo electrónico es obligatorio.',
                    'password' => 'El campo contraseña es obligatorio.',
                ],
            ],
            'badly formed email' => [
                ['email' => 'sin-arroba'],
                ['email' => 'El campo correo electrónico debe ser una dirección válida.'],
            ],
            'name too long' => [
                ['name' => str_repeat('a', 256)],
                ['name' => 'El campo nombre no puede tener más de 255 caracteres.'],
            ],
            'name that is not text' => [
                ['name' => ['Ana']],
                ['name' => 'El campo nombre debe ser texto.'],
            ],
        ];
    }
}
