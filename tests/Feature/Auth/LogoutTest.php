<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LogoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_makes_guest_and_invalidates_session(): void
    {
        // The test client does not send cookies back on its own: without an explicit id,
        // every request gets a new one and "the id changed" would always pass.
        $sessionId = Str::random(40);
        $this->withCookie(config('session.cookie'), $sessionId)
            ->actingAs(User::factory()->create())
            ->withSession(['x' => 1]);

        $this->get('/');
        $this->assertSame($sessionId, session()->getId());
        $token = session()->token();

        $this->post('/logout')->assertRedirect('/');

        $this->assertGuest();
        $this->assertNotSame($sessionId, session()->getId());
        $this->assertNotSame($token, session()->token());
        $this->assertNull(session('x'));
    }
}
