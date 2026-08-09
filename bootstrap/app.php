<?php

declare(strict_types=1);

use App\Http\Middleware\SetLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');

        // Appended, so it runs after the session has started and the user can be
        // resolved — both of which the locale is read from (FR-6.3).
        $middleware->appendToGroup('web', SetLocale::class);

        // Inbound provider webhooks are external POSTs: no CSRF token, they are
        // authenticated by signature instead (FR-1.7).
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API errors follow a single JSON envelope: { error: { code, message } }
        // (SPECIFICATION.md §6.5). Web requests keep Laravel's default handling.
        $exceptions->render(function (Throwable $e, Request $request): ?JsonResponse {
            if (! $request->is('api/*')) {
                return null;
            }

            $status = match (true) {
                $e instanceof ValidationException => 422,
                $e instanceof AuthenticationException => 401,
                $e instanceof ThrottleRequestsException => 429,
                $e instanceof ModelNotFoundException => 404,
                $e instanceof HttpExceptionInterface => $e->getStatusCode(),
                default => 500,
            };

            $code = match ($status) {
                401 => 'unauthenticated',
                403 => 'forbidden',
                404 => 'not_found',
                422 => 'validation_failed',
                429 => 'too_many_requests',
                default => $status >= 500 ? 'server_error' : 'error',
            };

            $message = match (true) {
                $e instanceof ValidationException => (string) collect($e->errors())->flatten()->first(),
                $status >= 500 && ! config('app.debug') => 'Server error.',
                $e->getMessage() !== '' => $e->getMessage(),
                default => 'Error.',
            };

            return response()->json(['error' => ['code' => $code, 'message' => $message]], $status);
        });
    })->create();
