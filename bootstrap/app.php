<?php

use App\Http\Middleware\LogSlowRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // OPS-67: log slow requests (web and api).
        $middleware->append(LogSlowRequests::class);

        // Add baseline security headers to every web response.
        // Browsers POST CSP violation reports without a CSRF token.
        $middleware->validateCsrfTokens(except: ['csp-report']);

        $middleware->web(append: [
            SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
