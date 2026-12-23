<?php

declare(strict_types=1);

// Only the rules the app uses; anything else falls back to the framework's English.
return [
    'confirmed' => 'The :attribute confirmation does not match.',
    'email' => 'The :attribute field must be a valid email address.',
    'max' => [
        'string' => 'The :attribute field may not be greater than :max characters.',
    ],
    'min' => [
        'string' => 'The :attribute field must be at least :min characters.',
    ],
    'regex' => 'The :attribute field contains invalid characters.',
    'required' => 'The :attribute field is required.',
    'string' => 'The :attribute field must be a string.',
    'unique' => 'The :attribute is already registered.',

    'attributes' => [
        'name' => 'name',
        'email' => 'email',
        'password' => 'password',
    ],
];
