<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Tests\TestCase;

class LocaleTest extends TestCase
{
    public function test_app_locale_is_english_and_auth_messages_are_translated(): void
    {
        $this->assertSame('en', app()->getLocale());
        $this->assertSame('en', app()->getFallbackLocale());

        $this->assertSame(
            'Incorrect email or password.',
            __('auth.failed'),
        );
        $this->assertSame('The password is incorrect.', __('auth.password'));
        $this->assertSame(
            'Too many login attempts. Try again in 30 seconds.',
            __('auth.throttle', ['seconds' => 30]),
        );
    }
}
