<?php

use App\Services\OpsAlerter;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Derrière Nginx (même serveur) : l'IP réelle du visiteur sert aux limites de débit.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->redirectGuestsTo('/admin/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Erreur grave : un e-mail à la personne d'astreinte (ALERT_EMAIL), au plus une fois par heure pour la même erreur.
        $exceptions->report(fn (Throwable $e) => app(OpsAlerter::class)->exception($e));
    })
    ->create();
