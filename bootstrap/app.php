<?php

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
        $middleware->trustProxies(at: '*');
        $middleware->redirectTo(guests: '/host/login');
        $middleware->alias([
            'auth.token' => \App\Http\Middleware\HostApiTokenAuth::class,
            'prevent.back' => \App\Http\Middleware\PreventBackHistory::class,
        ]);

        // Read all configured ePass developer dashboard routes dynamically from config/epass.php
        $epassConfigFile = dirname(__DIR__) . '/config/epass.php';
        $dashboardRouteEntries = [];
        if (file_exists($epassConfigFile)) {
            $epassConfig = require $epassConfigFile;
            $dashboardRouteEntries = (array) ($epassConfig['dashboard_routes'] ?? []);
        }

        $dashboardPaths = [];
        foreach ($dashboardRouteEntries as $alias => $routeOrUri) {
            $path = trim(str_replace('.', '/', (string) $routeOrUri), '/');
            if ($path !== '') {
                $dashboardPaths[] = $path;
                $dashboardPaths[] = $path . '/*';
            }
        }
        $dashboardPaths = array_values(array_unique($dashboardPaths));

        // Exempt mobile / API paths and all configured ePass dashboard gateway routes from CSRF.
        // These routes use Bearer-token auth or public-key crypto and do not use browser CSRF tokens.
        $middleware->validateCsrfTokens(except: array_merge([
            'api/*',           // /api/auth/profile, /api/auth/profile/update, etc.
            'host/auth/*',     // /host/auth/login-encrypted, /host/auth/register-encrypted
            'customer/auth/*', // /customer/auth/login-encrypted, /customer/auth/register-encrypted
        ], $dashboardPaths));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*'),
        );
    })->create();
