<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /presence : le « signe de vie » envoyé par TOUTES les pages du site, toutes les 15 s
 * (resources/js/multijoueur/invitations.js). Il garde à jour users.derniere_activite_at :
 *  - « en ligne » dans la liste d'amis ;
 *  - un membre de salon qui a fermé l'onglet est retiré au bout de 60 s.
 */
class PresenceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->user()->noterActivite(forcer: true);

        return response()->json(['ok' => true]);
    }
}
