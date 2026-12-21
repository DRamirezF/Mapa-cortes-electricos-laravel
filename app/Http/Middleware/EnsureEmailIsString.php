<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureEmailIsString
{
    /**
     * Fortify lowercases the email before validating it, so a value that is not
     * text would crash there; reject it first with a normal validation error.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $request->validate([
            'email' => ['nullable', 'string'],
        ]);

        return $next($request);
    }
}
