<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // En ligne, le site est derrière un proxy HTTPS (réseau Docker) : sans ça, Laravel fabriquerait des liens http://
        $middleware->trustProxies(at: ['172.16.0.0/12']);
        // Statut « en ligne » : note l'activité du joueur connecté (au plus 1 écriture par minute)
        $middleware->web(append: [\App\Http\Middleware\NoterActivite::class]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
