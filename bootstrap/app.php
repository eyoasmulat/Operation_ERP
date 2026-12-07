<?php

use App\Http\Middleware\CaptureAuditContext;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Audit\AccessDeniedRecorder;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            'api/*',
        ]);

        $middleware->web(append: [
            EnsureAccountIsActive::class,
            HandleInertiaRequests::class,
            CaptureAuditContext::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/telegram',
        ]);

        $middleware->redirectGuestsTo(function (Request $request): string {
            if ($request->header('X-Inertia')) {
                $request->session()->flash('status', 'Your session expired. Please sign in again.');
            }

            return route('login');
        });

        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Expired session / stale CSRF token (419) and throttled forms (429): send the person
        // somewhere useful with a message instead of an error screen inside the Inertia modal.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            // Audit 403s for signed-in people. Throttled, and it can never change the response.
            app(AccessDeniedRecorder::class)->record($request, $response->getStatusCode());

            if ($request->expectsJson()) {
                return $response;
            }

            if ($response->getStatusCode() === 419) {
                $redirect = $request->user() ? back() : redirect()->route('login');

                return $redirect->with('status', 'Your session expired. Please sign in again.');
            }

            if ($response->getStatusCode() === 429) {
                return back()->with('status', 'Too many attempts. Please wait a moment and try again.');
            }

            return $response;
        });
    })->create();
