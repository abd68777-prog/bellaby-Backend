<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\EnsureAppVersion;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\LogConfidentialAccess;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->throttleApi();
        $middleware->alias([
            'idempotent' => EnsureIdempotency::class,
            'log-access' => LogConfidentialAccess::class,
            'permission' => EnsurePermission::class,
        ]);
        // Both after signing in and before the URL's records are looked up: an
        // old app learns nothing but that, and a 403 does not tell which exist.
        $middleware->appendToGroup('api', EnsureAppVersion::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsureAppVersion::class);
        $middleware->prependToPriorityList(before: SubstituteBindings::class, prepend: EnsurePermission::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (): bool => true);
        $exceptions->render(fn (Throwable $exception) => (new ApiExceptionRenderer)($exception));
    })->create();
