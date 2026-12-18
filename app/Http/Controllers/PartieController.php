<?php

namespace App\Http\Controllers;

use App\Jeu\EtatPartie;
use App\Jeu\MoteurDeJeu;
use App\Models\Participant;
use App\Models\Partie;
use App\Models\TypeBateau;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Le contrôleur reste FIN : il vérifie la requête, appelle le moteur
 * de jeu (app/Jeu/MoteurDeJeu.php) et renvoie une vue ou du JSON.
 */
class PartieController extends Controller
{
    /** POST /parties/ia : nouvelle partie contre l'IA. */
    public function creerContreIA(Request $request): RedirectResponse
    {
        $partie = MoteurDeJeu::creerPartieContreIA($request->user());

        return redirect()->route('parties.placement', $partie);
    }

    /** GET /parties/{partie}/placement : maquette 07. */
    public function placement(Request $request, Partie $partie): View|RedirectResponse
    {
        $moi = $this->monParticipant($request, $partie);
        if ($moi->placement_valide) {
            return redirect()->route('parties.show', $partie);
        }

        return view('jeu.placement', [
            'partie' => $partie,
            'flotte' => TypeBateau::orderBy('id')->get(['id', 'nom', 'taille']),
        ]);
    }

    /** POST /parties/{partie}/placement (JSON) : enregistre flotte + caisses. */
    public function validerPlacement(Request $request, Partie $partie): JsonResponse
    {
        $moi = $this->monParticipant($request, $partie);

        $donnees = $request->validate([
            'navires' => ['required', 'array'],
            'navires.*.type_bateau_id' => ['required', 'integer'],
            'navires.*.x' => ['required', 'integer'],
            'navires.*.y' => ['required', 'integer'],
            'navires.*.orientation' => ['required', 'in:H,V'],
            'caisses' => ['required', 'array'],
            'caisses.*.x' => ['required', 'integer'],
            'caisses.*.y' => ['required', 'integer'],
        ]);

        (new MoteurDeJeu($partie))->validerPlacement($moi, $donnees['navires'], $donnees['caisses']);

        return response()->json(['redirection' => route('parties.show', $partie)]);
    }

    /** GET /parties/{partie} : maquette 08, la bataille. */
    public function show(Request $request, Partie $partie): View|RedirectResponse
    {
        $moi = $this->monParticipant($request, $partie);

        return match ($partie->statut) {
            'placement' => redirect()->route('parties.placement', $partie),
            'terminee' => redirect()->route('parties.fin', $partie),
            default => view('jeu.partie', ['partie' => $partie, 'etat' => EtatPartie::pour($moi)]),
        };
    }

    /** POST /parties/{partie}/tirs (JSON) : le joueur tire, puis l'IA répond. */
    public function tirer(Request $request, Partie $partie): JsonResponse
    {
        $moi = $this->monParticipant($request, $partie);
        $case = $request->validate([
            'x' => ['required', 'integer'],
            'y' => ['required', 'integer'],
        ]);

        $evenements = (new MoteurDeJeu($partie))->jouerTour($moi, $case['x'], $case['y']);
        $partie->refresh();

        return response()->json([
            'evenements' => $evenements,
            'etat' => EtatPartie::pour($moi->fresh()),
            'fin' => $partie->statut === 'terminee' ? route('parties.fin', $partie) : null,
        ]);
    }

    /** GET /parties/{partie}/fin : maquettes 09 (victoire) et 10 (défaite). */
    public function fin(Request $request, Partie $partie): View|RedirectResponse
    {
        $moi = $this->monParticipant($request, $partie);
        if ($partie->statut !== 'terminee') {
            return redirect()->route('parties.show', $partie);
        }

        $adversaires = $partie->participants()->where('equipe', '!=', $moi->equipe)->get();

        return view($moi->equipe === $partie->equipe_gagnante ? 'jeu.victoire' : 'jeu.defaite', [
            'partie' => $partie,
            'moi' => $moi,
            'joueur' => $request->user(),
            'adversaires' => $adversaires,
            'caisses' => $moi->caissesRecuperees()->get(),
            'naviresPerdus' => $moi->navires()->where('est_coule', true)->with('typeBateau')->get(),
            'naviresCoules' => $adversaires->flatMap(fn ($a) => $a->navires()->where('est_coule', true)->with('typeBateau')->get()),
            'tirsRecus' => $adversaires->sum('nb_tirs'),
            'touchesRecues' => $adversaires->sum('nb_touches'),
        ]);
    }

    /** Le participant du joueur connecté ; 403 s'il ne fait pas partie de la partie. */
    private function monParticipant(Request $request, Partie $partie): Participant
    {
        return $partie->participants()->where('user_id', $request->user()->id)->firstOr(fn () => abort(403));
    }
}
