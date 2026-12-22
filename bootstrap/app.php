<?php

use App\Exceptions\Outages\OutageLimitExceeded;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (OutageLimitExceeded $e, Request $request) {
            // Livewire also sends AJAX requests. Returning null skips OUR JSON
            // (message and Retry-After); Laravel's default handler still
            // applies. The inline message is M09's job: it catches
            // OutageLimitExceeded and calls addError('limit', ...).
            // Assumption: `X-Livewire` is the Livewire 3 header; to confirm in M09.
            if ($request->hasHeader('X-Livewire') || ! $request->expectsJson()) {
                return null;
            }

            $response = response()->json(['message' => $e->userMessage()], $e->status());

            if ($e->retryAfterSeconds() !== null) {
                $response->header('Retry-After', (string) $e->retryAfterSeconds());
            }

            return $response;
        });
    })->create();
