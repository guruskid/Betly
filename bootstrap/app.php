<?php

use App\Http\Middleware\AuthenticateMobile;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureNotSelfExcluded;
use App\Http\Middleware\EnsureSessionIsCurrent;
use App\Http\Middleware\SecurityHeaders;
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
        $middleware->alias([
            'admin' => EnsureAdmin::class,
            'mobile-auth' => AuthenticateMobile::class,
            'not-self-excluded' => EnsureNotSelfExcluded::class,
        ]);
        $middleware->append(SecurityHeaders::class);
        $middleware->web(append: [EnsureSessionIsCurrent::class]);
        // ngrok and production load balancers terminate TLS and forward the
        // original scheme in X-Forwarded-* headers. Trust them so generated
        // asset and route URLs use https instead of mixed-content http.
        $middleware->trustProxies(at: '*');
        $middleware->validateCsrfTokens(except: [
            'webhooks/paystack',
            'webhooks/bachs',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
