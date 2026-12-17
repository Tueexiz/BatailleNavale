<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware LÉGER : à chaque page, on note que le joueur connecté est actif.
 * User::noterActivite() n'écrit en base qu'une fois par minute au maximum.
 * Sert à afficher « en ligne » / « hors ligne » dans la liste d'amis.
 */
class NoterActivite
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->user()?->noterActivite();

        return $next($request);
    }
}
