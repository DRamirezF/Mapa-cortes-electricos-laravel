<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Actions\Fortify\CreateNewUser;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CreateNewUserTest extends TestCase
{
    use AuthPayloads;
    use RefreshDatabase;

    public function test_creates_user_and_rejects_invalid_with_same_keys(): void
    {
        $action = new CreateNewUser;

        $user = $action->create($this->validRegistration());

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'ana@example.com']);

        // The same error keys the HTTP form returns. The duplicate uses the exact email:
        // lowercasing happens at the HTTP edge, not inside the action.
        $invalid = [
            'duplicate email' => [[], ['email']],
            'short password' => [
                ['email' => 'new@example.com', 'password' => 'corta', 'password_confirmation' => 'corta'],
                ['password'],
            ],
            'unconfirmed password' => [
                ['email' => 'new@example.com', 'password_confirmation' => 'Distinta123'],
                ['password'],
            ],
            'empty fields' => [
                ['name' => '', 'email' => '', 'password' => '', 'password_confirmation' => ''],
                ['name', 'email', 'password'],
            ],
            'badly formed email' => [['email' => 'no-at-sign'], ['email']],
        ];

        foreach ($invalid as $case => [$overrides, $expectedKeys]) {
            try {
                $action->create($this->validRegistration($overrides));
                $this->fail("Case [{$case}] should have been rejected.");
            } catch (ValidationException $exception) {
                $this->assertSame($expectedKeys, array_keys($exception->errors()), $case);
            }
        }

        $this->assertSame(1, User::count());
    }
}
