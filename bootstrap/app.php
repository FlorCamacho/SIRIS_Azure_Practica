<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\VerificaAccesoRuta;
use App\Http\Middleware\VerificaAccesoAdmin;
use App\Http\Middleware\VerificaAccesoEnlace;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Azure App Service terminates TLS and forwards X-Forwarded-* headers.
        // Trust the platform proxy so Laravel generates https URLs and cookies.
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'verificaAccesoRuta' => VerificaAccesoRuta::class,
            'verificaAccesoAdmin' => VerificaAccesoAdmin::class,
            'verificaAccesoEnlace' => VerificaAccesoEnlace::class
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
