<?php

use App\Exceptions\Outages\OutageLimitExceeded;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Domain rejections are expected answers, not failures: they must not
        // fill the error log (D134 keeps the misconfiguration log explicit in
        // the action instead).
        $exceptions->dontReport(OutageLimitExceeded::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (OutageLimitExceeded $e, Request $request) {
            // Livewire also sends AJAX requests. Returning null skips OUR JSON
            // (message and Retry-After); Laravel's default handler still
            // applies. The inline message is M09's job: it catches
            // OutageLimitExceeded and calls addError('limit', ...).
            // The header Livewire sends is still to confirm in M09 (Livewire
            // is not installed yet); this check is a best-effort guess.
            if ($request->hasHeader('X-Livewire')) {
                return null;
            }

            // api/* is JSON even without an Accept header (shouldRenderJsonWhen
            // above): back() has no session to redirect to there.
            if ($request->is('api/*') || $request->expectsJson()) {
                $response = response()->json(['message' => $e->userMessage()], $e->status());

                if ($e->retryAfterSeconds() !== null) {
                    $response->header('Retry-After', (string) $e->retryAfterSeconds());
                }

                return $response;
            }

            // Plain HTML form post: go back to the form with the message next
            // to it instead of an error page (L161, REQ-14).
            return back()->withInput()->withErrors(['limit' => $e->userMessage()]);
        });
    })->create();
