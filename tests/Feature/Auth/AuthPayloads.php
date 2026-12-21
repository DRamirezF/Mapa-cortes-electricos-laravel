<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

trait AuthPayloads
{
    /**
     * Valid registration data; each test overrides only what it wants to break.
     */
    protected function validRegistration(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana Pérez',
            'email' => 'ana@example.com',
            'password' => 'Secreta123',
            'password_confirmation' => 'Secreta123',
        ], $overrides);
    }
}
