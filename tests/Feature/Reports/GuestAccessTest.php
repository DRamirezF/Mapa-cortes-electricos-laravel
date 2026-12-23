<?php

declare(strict_types=1);

namespace Tests\Feature\Reports;

use App\Models\Outage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class GuestAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_is_redirected_to_login_and_returned_to_my_reports(): void
    {
        $this->get(route('reports.index'))->assertRedirect(route('login'));

        $user = User::factory()->create(['password' => 'Secreta123']);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'Secreta123',
        ])->assertRedirect(route('reports.index'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_guest_is_redirected_from_create_and_edit(): void
    {
        $outage = Outage::factory()->create();

        $this->get(route('reports.create'))->assertRedirect(route('login'));
        $this->get(route('reports.edit', $outage))->assertRedirect(route('login'));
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
