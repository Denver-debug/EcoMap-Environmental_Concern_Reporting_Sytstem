<?php

use App\Exceptions\ApiExceptionHandler;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureTwoFactorEnrolled;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Version 1 of the API, served at /api/v1 (route names "v1.api.*").
            Route::middleware('api')
                ->prefix('api/v1')
                ->name('v1.')
                ->group(base_path('routes/api_v1.php'));

            // The unversioned /api prefix serves the same version 1 routes under
            // their original names, so existing clients keep working unchanged.
            Route::middleware('api')
                ->prefix('api')
                ->group(base_path('routes/api_v1.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // Outermost in the group, so responses for errors raised by later middleware get the headers too.
        $middleware->api(prepend: [SecurityHeaders::class]);

        $middleware->alias([
            'active' => EnsureUserIsActive::class,
            'feature' => EnsureFeatureEnabled::class,
            'two-factor' => EnsureTwoFactorEnrolled::class,
            // Replaces Laravel's version, which redirects to a server page.
            'verified' => EnsureEmailIsVerified::class,
        ]);

        // API guests always receive a JSON 401; there is no server login page.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : rtrim((string) config('ecomap.frontend_url'), '/').'/login',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // API errors keep one JSON shape; see App\Exceptions\ApiExceptionHandler.
        $exceptions->render(fn (Throwable $exception, Request $request) => $request->is('api/*')
            ? app(ApiExceptionHandler::class)->render($exception)
            : null);
    })->create();
