<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /presence : le « signe de vie » envoyé par TOUTES les pages du site, toutes les 15 s
 * (resources/js/multijoueur/invitations.js). Il garde à jour users.derniere_activite_at :
 *  - « en ligne » dans la liste d'amis ;
 *  - un membre de salon qui a fermé l'onglet est retiré au bout de 60 s
 *    (10 s si le navigateur a signalé la fermeture : { depart: true }, cf. resources/js/presence.js).
 */
class PresenceController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        // Page fermée (fetch keepalive au « pagehide ») : départ propre
        if ($request->boolean('depart')) {
            $request->user()->signalerDepart();

            return response()->json(['ok' => true]);
        }

        $request->user()->noterActivite(forcer: true);

        return response()->json(['ok' => true]);
    }
}
