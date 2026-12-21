<?php

declare(strict_types=1);

// Only the rules the app uses; anything else falls back to English.
return [
    'confirmed' => 'La confirmación del campo :attribute no coincide.',
    'email' => 'El campo :attribute debe ser una dirección válida.',
    'max' => [
        'string' => 'El campo :attribute no puede tener más de :max caracteres.',
    ],
    'min' => [
        'string' => 'El campo :attribute debe tener al menos :min caracteres.',
    ],
    'regex' => 'El campo :attribute contiene caracteres no válidos.',
    'required' => 'El campo :attribute es obligatorio.',
    'string' => 'El campo :attribute debe ser texto.',
    'unique' => 'El campo :attribute ya está registrado.',

    'attributes' => [
        'name' => 'nombre',
        'email' => 'correo electrónico',
        'password' => 'contraseña',
    ],
];
