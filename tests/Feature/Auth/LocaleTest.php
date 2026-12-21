<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Tests\TestCase;

class LocaleTest extends TestCase
{
    public function test_app_locale_is_spanish_and_auth_messages_are_translated(): void
    {
        $this->assertSame('es', app()->getLocale());
        $this->assertSame('en', app()->getFallbackLocale());

        $this->assertSame(
            'Las credenciales no coinciden con nuestros registros.',
            __('auth.failed'),
        );
        $this->assertSame('La contraseña es incorrecta.', __('auth.password'));
        $this->assertSame(
            'Demasiados intentos de inicio de sesión. Vuelve a intentarlo en 30 segundos.',
            __('auth.throttle', ['seconds' => 30]),
        );
    }
}
