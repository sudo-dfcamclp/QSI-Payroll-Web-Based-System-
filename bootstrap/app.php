<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {

        $middleware->alias([
            'role'       => \App\Http\Middleware\CheckRole::class,
            'permission' => \App\Http\Middleware\CheckPermission::class,
        ]);

        $middleware->web(append: [
            \App\Http\Middleware\PreventBackButtonCaching::class,
        ]);

    })
    ->withExceptions(function (Exceptions $exceptions): void {

        /*
        |--------------------------------------------------------------------------
        | CSRF TOKEN MISMATCH (419) — Friendly message
        |--------------------------------------------------------------------------
        |
        |  - AJAX / JSON requests : JSON response with friendly message
        |  - Full-page requests   : Blade error page (errors/419.blade.php)
        |
        */

        $exceptions->render(function (TokenMismatchException $e, $request) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your session has expired or your security token is outdated. Please refresh the page and try again.',
                    'code'    => 'CSRF_TOKEN_MISMATCH',
                    'action'  => 'refresh',
                ], 419);
            }

            return response()->view('errors.419', [], 419);
        });

        // Hindi kailangan i-report ang CSRF mismatch (normal user behavior)
        $exceptions->dontReport([
            TokenMismatchException::class,
        ]);

    })->create();