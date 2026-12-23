<?php

namespace App\Http\Controllers;

use App\Events\PartieDemarree;
use App\Events\PartieTerminee;
use App\Events\PlacementValide;
use App\Events\TirEffectue;
use App\Events\TourPasse;
use App\Jeu\EtatPartie;
use App\Jeu\MoteurDeJeu;
use App\Models\Participant;
use App\Models\Partie;
use App\Models\TypeBateau;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\View\View;

/**
 * Le contrôleur reste FIN : il vérifie la requête, appelle le moteur
 * de jeu (app/Jeu/MoteurDeJeu.php) et renvoie une vue ou du JSON.
 *
 * En ligne (1v1 ou équipes), il DIFFUSE aussi ce qui s'est passé aux autres
 * joueurs avec Reverb (événements dans app/Events, canal privé "partie.{id}").
 * Contre l'IA, rien n'est diffusé : la réponse HTTP suffit.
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

        $mesBateaux = $request->user()->bateaux()->get()->keyBy('type_bateau_id');

        return view('jeu.placement', [
            'partie' => $partie,
            'moi' => $moi,
            'flotte' => TypeBateau::orderBy('id')->get(['id', 'nom', 'taille'])
                ->map(fn ($type) => $type->toArray() + ['bateau' => $mesBateaux->get($type->id)?->nom]),
            // Chrono de placement (en ligne) : échéance et heure du serveur, en millisecondes
            'chrono' => self::chronoPlacement($partie),
            // En équipe : ce que mes coéquipiers ont déjà validé (affiché en 3D, cases interdites)
            'allies' => $this->placementDesAllies($moi),
        ]);
    }

    /** GET /parties/{partie}/allies (JSON) : rechargé quand un coéquipier valide son placement. */
    public function allies(Request $request, Partie $partie): JsonResponse
    {
        return response()->json($this->placementDesAllies($this->monParticipant($request, $partie)));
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

        $evenementsIa = (new MoteurDeJeu($partie))->validerPlacement($moi, $donnees['navires'], $donnees['caisses']);
        $partie->refresh();

        if ($partie->mode !== 'ia') {
            // Les autres voient « X a validé » ; si j'étais le dernier, tout le monde passe à la bataille
            PlacementValide::diffuser($partie, $moi);
            if ($partie->statut === 'en_cours') {
                PartieDemarree::diffuser($partie);
            }
            if ($evenementsIa) {
                TirEffectue::diffuser($partie, null, $evenementsIa);
            }
        }

        return response()->json(['redirection' => route('parties.show', $partie)]);
    }

    /**
     * POST /parties/{partie}/placement-expire (JSON) : le chrono de placement affiché est à 0.
     * Comme pour le tour : n'importe quel participant peut l'appeler, le SERVEUR vérifie
     * l'heure (422 si trop tôt) et ne fait le placement automatique qu'une seule fois.
     */
    public function placementExpire(Request $request, Partie $partie): JsonResponse
    {
        $this->monParticipant($request, $partie);

        $resultat = (new MoteurDeJeu($partie))->placementExpire();
        self::diffuserPlacementAutomatique($partie->fresh(), $resultat);

        return response()->json(['redirection' => route('parties.show', $partie)]);
    }

    /**
     * Prévient tous les joueurs d'un placement automatique (route ci-dessus et commande
     * planifiée parties:verifier-chronos) : « X a été placé », puis la partie démarre.
     */
    public static function diffuserPlacementAutomatique(Partie $partie, array $resultat): void
    {
        foreach ($resultat['places'] as $participant) {
            PlacementValide::diffuser($partie, $participant);
        }
        if ($partie->statut === 'en_cours') {
            PartieDemarree::diffuser($partie);
        }
        if ($resultat['evenements']) {
            TirEffectue::diffuser($partie, null, $resultat['evenements']);
        }
    }

    /** L'échéance du placement et l'heure du serveur (ms), ou null s'il n'y a pas de chrono. */
    public static function chronoPlacement(Partie $partie): ?array
    {
        if ($partie->statut !== 'placement' || $partie->fin_placement_at === null) {
            return null;
        }

        return [
            'fin' => $partie->fin_placement_at->getTimestampMs(),
            'duree' => config('jeu.chrono.duree_placement'),
            'maintenant' => now()->getTimestampMs(),
            'url' => route('parties.placement.expire', $partie),
        ];
    }

    /** GET /parties/{partie} : maquette 08, la bataille. */
    public function show(Request $request, Partie $partie): View|RedirectResponse
    {
        $moi = $this->monParticipant($request, $partie);
        // Brouillage radar : la barre du haut cache aussi mon trésor et mon niveau (une caisse se verrait)
        ViewFacade::share('tresorMasque', $partie->statut === 'en_cours' && $moi->effet('tirs_brouilles', []) !== []);

        return match ($partie->statut) {
            // Placement validé mais les autres n'ont pas fini : écran d'attente
            'placement' => $moi->placement_valide
                ? view('jeu.attente', ['partie' => $partie, 'etat' => EtatPartie::pour($moi), 'chrono' => self::chronoPlacement($partie)])
                : redirect()->route('parties.placement', $partie),
            'terminee' => redirect()->route('parties.fin', $partie),
            default => view('jeu.partie', ['partie' => $partie, 'etat' => EtatPartie::pour($moi)]),
        };
    }

    /** GET /parties/{partie}/etat (JSON) : MON état, rechargé après chaque tir reçu par Reverb. */
    public function etat(Request $request, Partie $partie): JsonResponse
    {
        return response()->json(EtatPartie::pour($this->monParticipant($request, $partie)));
    }

    /** POST /parties/{partie}/tirs (JSON) : le joueur tire, puis les IA éventuelles répondent. */
    public function tirer(Request $request, Partie $partie): JsonResponse
    {
        $moi = $this->monParticipant($request, $partie);
        $case = $request->validate([
            'x' => ['required', 'integer'],
            'y' => ['required', 'integer'],
        ]);

        $evenements = (new MoteurDeJeu($partie))->jouerTour($moi, $case['x'], $case['y']);
        $partie->refresh();

        // En ligne : les autres joueurs reçoivent le tir (sauf moi : j'ai déjà la réponse HTTP)
        if ($partie->mode !== 'ia') {
            TirEffectue::diffuserAuxAutres($partie, $moi, $evenements);
        }

        return response()->json([
            // Brouillé : je ne dois pas voir le résultat de mes propres tirs
            'evenements' => MoteurDeJeu::masquerTirsBrouilles($evenements),
            'etat' => EtatPartie::pour($moi->fresh()),
            'fin' => $partie->statut === 'terminee' ? route('parties.fin', $partie) : null,
        ]);
    }

    /* ------------------------------------------------------------------ */
    /* Chrono et déconnexion (cf. obsidian/Chrono et déconnexion.md)        */
    /* ------------------------------------------------------------------ */

    /**
     * POST /parties/{partie}/temps-ecoule (JSON) : le chrono affiché est à 0.
     * N'importe quel participant peut l'appeler ; le SERVEUR vérifie l'heure
     * (422 si c'est trop tôt) et ne passe le tour qu'une seule fois.
     */
    public function tempsEcoule(Request $request, Partie $partie): JsonResponse
    {
        $moi = $this->monParticipant($request, $partie);
        $moi->signeDeVie(actif: false); // il est là, mais ça ne prouve pas qu'il joue

        $evenements = (new MoteurDeJeu($partie))->tempsEcoule();
        $partie->refresh();

        TourPasse::diffuserAuxAutres($partie, $evenements);

        return response()->json([
            'evenements' => $evenements,
            'etat' => EtatPartie::pour($moi->fresh()),
            'fin' => $partie->statut === 'terminee' ? route('parties.fin', $partie) : null,
        ]);
    }

    /**
     * POST /parties/{partie}/presence (JSON) : le « heartbeat », toutes les 15 s.
     * actif = le joueur a bougé la souris / tapé au clavier depuis le dernier appel :
     * dans ce cas seulement, son compteur de tours manqués repart à 0.
     * Réponse : la présence de chacun et le forfait possible.
     */
    public function presence(Request $request, Partie $partie): JsonResponse
    {
        $moi = $this->monParticipant($request, $partie);

        // Page fermée (fetch keepalive au « pagehide ») : 10 s pour revenir, sinon déconnecté
        if ($request->boolean('depart')) {
            $moi->signalerDepart();

            return response()->json(['ok' => true]);
        }

        $moi->signeDeVie(actif: $request->boolean('actif', true));

        return response()->json(EtatPartie::presence($moi->fresh()));
    }

    /** POST /parties/{partie}/forfait (JSON) : réclamer la victoire, tous mes adversaires sont déconnectés. */
    public function forfait(Request $request, Partie $partie): JsonResponse
    {
        $moi = $this->monParticipant($request, $partie);
        $moi->signeDeVie();

        (new MoteurDeJeu($partie))->reclamerForfait($moi);
        PartieTerminee::diffuser($partie->fresh(), 'forfait', MoteurDeJeu::nomDe($moi));

        return response()->json(['url' => route('parties.fin', $partie)]);
    }

    /** POST /parties/{partie}/abandon : défaite pour mon équipe, victoire pour l'autre. */
    public function abandonner(Request $request, Partie $partie): RedirectResponse
    {
        $moi = $this->monParticipant($request, $partie);
        (new MoteurDeJeu($partie))->abandonner($moi);

        if ($partie->mode !== 'ia') {
            PartieTerminee::diffuser($partie->fresh(), 'abandon', MoteurDeJeu::nomDe($moi));
        }

        return redirect()->route('parties.fin', $partie);
    }

    /** GET /parties/{partie}/fin : maquettes 09 (victoire) et 10 (défaite). */
    public function fin(Request $request, Partie $partie): View|RedirectResponse
    {
        $moi = $this->monParticipant($request, $partie);
        if ($partie->statut !== 'terminee') {
            return redirect()->route('parties.show', $partie);
        }

        // Tout est chargé en une fois (pas une requête par adversaire : jusqu'à 16 en 16v16)
        $participants = $partie->participants()->with('user', 'navires.typeBateau')->get();
        $adversaires = $participants->where('equipe', '!=', $moi->equipe)->values();
        $allies = $participants->where('equipe', $moi->equipe)->where('id', '!=', $moi->id)->values();

        // Partie abandonnée par tous les joueurs : ni victoire ni défaite (equipe_gagnante = null)
        $vue = match (true) {
            $partie->equipe_gagnante === null => 'jeu.sans-vainqueur',
            $moi->equipe === $partie->equipe_gagnante => 'jeu.victoire',
            default => 'jeu.defaite',
        };

        return view($vue, [
            'partie' => $partie,
            'moi' => $moi,
            'joueur' => $request->user(),
            'adversaires' => $adversaires,
            'allies' => $allies,
            // Celui qui a abandonné (s'il y en a un) : l'écran de fin l'explique
            'abandon' => $participants->first(fn ($p) => $p->effet('abandon', false)),
            // Victoire par forfait : les adversaires déconnectés
            'forfait' => $participants->first(fn ($p) => $p->effet('forfait', false)),
            // Revanche : retour au salon si la partie venait d'un salon dont je suis encore membre
            'salon' => $partie->salon && $partie->salon->aPourMembre($request->user()) ? $partie->salon : null,
            'caisses' => $moi->caissesRecuperees()->get(),
            'naviresPerdus' => $moi->navires()->where('est_coule', true)->with('typeBateau')->get(),
            'naviresCoules' => $adversaires->flatMap(fn ($a) => $a->navires->where('est_coule', true)),
            'tirsRecus' => $adversaires->sum('nb_tirs'),
            'touchesRecues' => $adversaires->sum('nb_touches'),
        ]);
    }

    /** Navires et caisses déjà validés par mes coéquipiers (vide en 1v1). */
    private function placementDesAllies(Participant $moi): array
    {
        $coequipiers = $moi->partie->participants()->where('equipe', $moi->equipe)->where('id', '!=', $moi->id)
            ->with('navires.typeBateau', 'navires.bateau', 'caissesPosees', 'user')->get();

        return [
            'navires' => $coequipiers->flatMap(fn ($p) => $p->navires->map(fn ($n) => MoteurDeJeu::decrireNavire($n)))->values()->all(),
            'caisses' => $coequipiers->flatMap(fn ($p) => $p->caissesPosees->map(fn ($c) => ['x' => $c->x, 'y' => $c->y]))->values()->all(),
            'joueurs' => $coequipiers->map(fn ($p) => ['nom' => MoteurDeJeu::nomDe($p), 'valide' => $p->placement_valide])->all(),
        ];
    }

    /** Le participant du joueur connecté ; 403 s'il ne fait pas partie de la partie. */
    private function monParticipant(Request $request, Partie $partie): Participant
    {
        return $partie->participants()->where('user_id', $request->user()->id)->firstOr(fn () => abort(403));
    }
}
