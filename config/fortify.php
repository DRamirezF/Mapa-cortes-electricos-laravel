<?php

declare(strict_types=1);

use Laravel\Fortify\Features;

// Trimmed on purpose: only the keys this app relies on. The package merges its
// defaults for the rest, which are only read by routes and flows we do not use.
return [
    'guard' => 'web',

    'username' => 'email',

    // Emails are stored and compared in lowercase.
    'lowercase_usernames' => true,

    // Destination after login and registration. The package default is /home.
    'home' => '/',

    // Naming the limiter disables Fortify's internal one, which answers with a
    // validation redirect instead of a 429.
    'limiters' => [
        'login' => 'login',
    ],

    'features' => [
        Features::registration(),
    ],
];
