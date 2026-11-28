<?php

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
        // Las peticiones del frontend (dominios de SANCTUM_STATEFUL_DOMAINS)
        // usan cookies, sesión y protección CSRF también en las rutas /api.
        $middleware->statefulApi();

        // Sin sesión, Laravel redirige por defecto a una ruta "login", que en
        // esta app no existe (el login es una pantalla del frontend). En la
        // API no se redirige: se responde 401 en JSON, también cuando la
        // petición no pide JSON (por ejemplo, una etiqueta <img> que carga
        // una foto con la sesión caducada).
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('api/*') ? null : '/',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
