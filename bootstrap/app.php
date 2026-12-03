<?php

use App\Http\Middleware\EnsureActiveWorkspaceUser;
use App\Http\Middleware\EnsureKioskConnectorToken;
use App\Http\Middleware\FormFeedback;
use App\Http\Middleware\SecurityHeaders;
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
        $middleware->appendToGroup('web', FormFeedback::class);
        $middleware->appendToGroup('web', SecurityHeaders::class);
        $middleware->validateCsrfTokens(except: ['api/kiosk/*']);
        $middleware->alias(['workspace.active' => EnsureActiveWorkspaceUser::class, 'kiosk.connector' => EnsureKioskConnectorToken::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
