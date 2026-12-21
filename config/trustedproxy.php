<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated IPs or ranges of the proxies in front of the app.
    | Empty by default: X-Forwarded-For is then ignored and a client cannot
    | forge its IP to dodge the rate limits. Set it only behind a proxy you
    | control (D60).
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

];
