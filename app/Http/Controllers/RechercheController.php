<?php

namespace App\Http\Controllers;

use App\Events\RechercheLancee;
use App\Models\Recherche;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/** « Duel en ligne » : la page cherche un adversaire toute seule (resources/js/multijoueur/recherche.js). */
class RechercheController extends Controller
{
    /** GET /recherche */
    public function index(Request $request): View|RedirectResponse
    {
        if ($partie = $request->user()->partieEnLigne()) {
            return redirect()->route('parties.show', $partie);
        }

        return view('recherche', ['joueur' => $request->user()]);
    }

    /** POST /recherche (JSON) : je cherche toujours. Répond avec le duel dès qu'il existe. */
    public function avancer(Request $request): JsonResponse
    {
        $moi = $request->user();
        $partie = Recherche::avancer($moi);

        $presents = User::where('id', '!=', $moi->id)->where('statut_presence', '!=', 'hors_ligne')
            ->where('derniere_activite_at', '>=', now()->subSeconds(config('jeu.deconnexion.delai_inactivite')));

        if ($partie) {
            $adversaire = $partie->participants()->where('user_id', '!=', $moi->id)->first()?->user;

            return response()->json([
                'url' => route('parties.show', $partie),
                'adversaire' => $adversaire ? ['pseudo' => $adversaire->pseudo] + $adversaire->grade() : null,
            ]);
        }

        // Prévient ceux qui sont sur le site et pas déjà en partie en ligne (au plus une fois toutes les 2 min)
        if (Cache::add("recherche-annoncee:{$moi->id}", true, 120)) {
            $ids = (clone $presents)->where('statut_presence', '!=', 'en_partie')
                ->latest('derniere_activite_at')->limit(50)->pluck('id')->all();
            if ($ids) {
                RechercheLancee::diffuser($moi, $ids);
            }
        }

        return response()->json(['url' => null, 'enLigne' => $presents->count()]);
    }

    /** POST /recherche/quitter : la page est fermée ou quittée. */
    public function quitter(Request $request): JsonResponse
    {
        Recherche::whereKey($request->user()->id)->delete();

        return response()->json(['ok' => true]);
    }
}
