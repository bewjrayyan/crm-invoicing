<?php

use App\Http\Middleware\EnsureLegacyWritesEnabled;
use App\Http\Middleware\RequireStaffAdministrator;
use App\Http\Middleware\RequireStaffCapability;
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
        $middleware->alias([
            'legacy.writes' => EnsureLegacyWritesEnabled::class,
            'staff.admin' => RequireStaffAdministrator::class,
            'staff.can' => RequireStaffCapability::class,
        ]);

        $middleware->redirectGuestsTo(
            fn (Request $request): string => $request->is('admin', 'admin/*')
                ? route('staff.login')
                : route('client.login'),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
