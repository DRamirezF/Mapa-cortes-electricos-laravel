<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Laravel\Fortify\Contracts\CreatesNewUsers;

final class CreateNewUser implements CreatesNewUsers
{
    /**
     * The registration rules live here only, so they also apply outside HTTP.
     */
    public function create(array $input): User
    {
        // The regex rejects null bytes (PostgreSQL truncates them) and invalid
        // UTF-8 (with /u it does not match). "bail" stops before max, unique
        // and bcrypt, so no unsafe value reaches the database or the hasher.
        Validator::make($input, [
            'name' => ['bail', 'required', 'string', 'regex:/^[^\x00]*$/u', 'max:255'],
            'email' => ['bail', 'required', 'string', 'regex:/^[^\x00]*$/u', 'email', 'max:255', Rule::unique(User::class)],
            'password' => ['bail', 'required', 'string', 'regex:/^[^\x00]*$/u', Password::defaults(), 'confirmed'],
        ])->validate();

        return User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            // Hashed by the model's "hashed" cast.
            'password' => $input['password'],
        ]);
    }
}
