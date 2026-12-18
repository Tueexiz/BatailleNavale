<?php

namespace App\Http\Controllers;

use App\Events\InvitationSalon;
use App\Events\PartieLancee;
use App\Events\SalonMisAJour;
use App\Jeu\MoteurDeJeu;
use App\Models\Salon;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Salon multijoueur (maquette 06).
 *
 * Chaque action qui change le salon se termine par SalonMisAJour::diffuser($salon) :
 * tous les membres reçoivent le nouvel état par Reverb, sans recharger la page.
 * Les actions de la page du salon sont appelées en AJAX (axios) et renvoient du JSON.
 */
class SalonController extends Controller
{
    /** GET /salons : créer un salon, rejoindre par code, liste des salons ouverts. */
    public function index(Request $request): View
    {
        $moi = $request->user();

        return view('salons.index', [
            // Les salons PUBLICS ouverts où il reste de la place (un salon privé ne se rejoint que par code ou invitation)
            'salonsOuverts' => Salon::where('statut', 'ouvert')->where('est_prive', false)->with('hote')->withCount('membres')->latest()->get()
                ->filter(fn (Salon $s) => $s->membres_count < 2 * $s->taille_equipe),
            // Le salon où je suis déjà, pour y retourner
            'monSalon' => Salon::where('statut', '!=', 'ferme')
                ->whereHas('membres', fn ($q) => $q->where('users.id', $moi->id))->first(),
        ]);
    }

    /** POST /salons : créer un salon (mode 1v1 ou équipes NvN). */
    public function creer(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'taille_equipe' => ['required', 'integer', 'between:1,16'],
            'est_prive' => ['nullable', 'boolean'], // case à cocher « Salon privé »
        ]);

        $salon = Salon::creerPar($request->user(), (int) $donnees['taille_equipe'], $request->boolean('est_prive'));

        return redirect()->route('salons.show', $salon);
    }

    /** POST /salons/rejoindre : rejoindre avec un code. */
    public function rejoindreParCode(Request $request): RedirectResponse
    {
        $donnees = $request->validate(['code' => ['required', 'string', 'max:8']]);
        $salon = Salon::where('code', strtoupper(trim($donnees['code'])))->first();

        if (! $salon || $salon->statut === 'ferme') {
            throw ValidationException::withMessages(['code' => 'Aucun salon ouvert avec ce code.']);
        }

        // Le code suffit, même pour un salon privé : c'est le « mot de passe » du salon
        return $this->ajouterEtAfficher($request, $salon);
    }

    /**
     * POST /salons/{salon}/rejoindre : depuis la liste des salons ouverts (publics).
     * Un salon PRIVÉ refuse : il faut son code (l'invitation envoie aussi le code).
     */
    public function rejoindre(Request $request, Salon $salon): RedirectResponse
    {
        if ($salon->est_prive && ! $salon->aPourMembre($request->user())) {
            throw ValidationException::withMessages(['code' => 'Ce salon est privé : rejoins-le avec son code ou une invitation.']);
        }

        return $this->ajouterEtAfficher($request, $salon);
    }

    /** Ajoute le joueur au salon (par code, invitation ou liste), prévient les membres et l'y emmène. */
    private function ajouterEtAfficher(Request $request, Salon $salon): RedirectResponse
    {
        $salon->ajouterMembre($request->user());
        SalonMisAJour::diffuser($salon);

        return redirect()->route('salons.show', $salon);
    }

    /** GET /salons/{salon} : la page du salon. */
    public function show(Request $request, Salon $salon): View|RedirectResponse
    {
        if (! $salon->aPourMembre($request->user())) {
            return redirect()->route('salons.index')->withErrors(['code' => 'Tu ne fais pas partie de ce salon. Rejoins-le avec son code.']);
        }
        if ($salon->statut === 'ouvert') {
            Salon::changerPresence([$request->user()->id], 'en_salon');
        }
        $this->retirerLesInactifs($salon);

        return view('salons.show', ['salon' => $salon, 'etat' => $salon->etat(), 'amis' => $this->amisEnLigne($request->user(), $salon)]);
    }

    /** GET /salons/{salon}/etat (JSON) : pour se resynchroniser. */
    public function etat(Request $request, Salon $salon): JsonResponse
    {
        $this->verifierMembre($request, $salon);
        $this->retirerLesInactifs($salon);

        return response()->json($salon->etat());
    }

    /**
     * POST /salons/{salon}/presence (JSON) : heartbeat de la page du salon, toutes les 15 s.
     * Je donne signe de vie, et au passage les membres partis sans prévenir sont retirés.
     */
    public function presence(Request $request, Salon $salon): JsonResponse
    {
        $this->verifierMembre($request, $salon);
        $request->user()->noterActivite(forcer: true);
        $this->retirerLesInactifs($salon);

        // + ma liste d'amis en ligne (à inviter), rafraîchie à chaque battement
        return response()->json($salon->etat() + ['amis' => $this->amisEnLigne($request->user(), $salon)]);
    }

    /** POST /salons/{salon}/quitter. Si l'hôte part, un autre membre devient hôte. */
    public function quitter(Request $request, Salon $salon): RedirectResponse
    {
        // Sécurité : sinon on pouvait « quitter » le salon d'un autre (et fausser son statut de présence)
        $this->verifierMembre($request, $salon);
        $salon->retirerMembre($request->user());
        SalonMisAJour::diffuser($salon);

        return redirect()->route('salons.index');
    }

    /** POST /salons/{salon}/equipe : passer dans l'autre équipe. */
    public function changerEquipe(Request $request, Salon $salon): JsonResponse
    {
        $this->verifierMembre($request, $salon);
        $this->verifierOuvert($salon);

        $salon->changerEquipe($request->user());

        return $this->repondre($salon);
    }

    /** POST /salons/{salon}/pret : je suis prêt / je ne le suis plus. */
    public function basculerPret(Request $request, Salon $salon): JsonResponse
    {
        $this->verifierMembre($request, $salon);
        $this->verifierOuvert($salon);

        $salon->basculerPret($request->user());

        return $this->repondre($salon);
    }

    /** POST /salons/{salon}/expulser/{membre} : réservé à l'hôte. */
    public function expulser(Request $request, Salon $salon, User $membre): JsonResponse
    {
        $this->verifierHote($request, $salon);
        // Pas d'expulsion pendant une partie (le joueur y participe encore)
        $this->verifierOuvert($salon);
        if ($membre->id === $request->user()->id) {
            throw ValidationException::withMessages(['membre' => 'Tu ne peux pas t\'expulser toi-même : quitte le salon.']);
        }
        // Un joueur qui n'est pas dans le salon : sinon son statut de présence serait faussé
        if (! $salon->aPourMembre($membre)) {
            throw ValidationException::withMessages(['membre' => "{$membre->pseudo} n'est pas dans ce salon."]);
        }

        $salon->retirerMembre($membre);

        return $this->repondre($salon);
    }

    /** POST /salons/{salon}/inviter : envoie une invitation à un joueur, par son pseudo. */
    public function inviter(Request $request, Salon $salon): JsonResponse
    {
        $this->verifierMembre($request, $salon);
        $donnees = $request->validate(['pseudo' => ['required', 'string', 'max:30']]);

        $invite = User::where('pseudo', $donnees['pseudo'])->first();
        if (! $invite) {
            throw ValidationException::withMessages(['pseudo' => 'Aucun joueur avec ce pseudo.']);
        }
        if ($salon->aPourMembre($invite)) {
            throw ValidationException::withMessages(['pseudo' => "{$invite->pseudo} est déjà dans le salon."]);
        }

        InvitationSalon::diffuser($salon, $request->user(), $invite);

        return response()->json(['message' => "Invitation envoyée à {$invite->pseudo}. S'il n'est pas connecté, donne-lui le code {$salon->code}."]);
    }

    /** POST /salons/{salon}/lancer : l'hôte lance la partie (option : compléter avec des IA). */
    public function lancer(Request $request, Salon $salon): JsonResponse
    {
        $this->verifierHote($request, $salon);
        $avecIa = $request->boolean('completer_ia');

        // VERROU sur le salon : un double-clic sur « Lancer » envoie deux requêtes presque en
        // même temps. La 2e attend la fin de la 1re, relit le salon (« en_partie ») et est refusée :
        // une seule partie est créée.
        $partie = DB::transaction(function () use ($salon, $avecIa) {
            $salon = Salon::lockForUpdate()->findOrFail($salon->id);
            if ($raison = $salon->raisonBlocageLancement($avecIa)) {
                throw ValidationException::withMessages(['lancement' => $raison]);
            }

            return MoteurDeJeu::creerPartieDepuisSalon($salon, $avecIa);
        });

        // Tout le monde part vers le placement (l'hôte aussi, avec la réponse JSON)
        PartieLancee::diffuser($salon, $partie);

        return response()->json(['url' => route('parties.placement', $partie)]);
    }

    /* --------------------------------------------------------------------- */

    /**
     * Mes amis EN LIGNE (pour les inviter d'un clic), avec leur statut :
     * en_ligne, en_salon ou en_partie (accesseur User::presence). Ceux qui sont
     * déjà dans ce salon sont signalés (pas de bouton « Inviter »).
     */
    private function amisEnLigne(User $moi, Salon $salon): array
    {
        $membres = $salon->membres()->pluck('users.id')->all();

        return $moi->amis()
            ->filter(fn (User $ami) => $ami->presence !== 'hors_ligne')
            ->sortBy('pseudo')
            ->map(fn (User $ami) => [
                'id' => $ami->id,
                'pseudo' => $ami->pseudo,
                'niveau' => $ami->niveau,
                'presence' => $ami->presence,
                'dansLeSalon' => in_array($ami->id, $membres),
            ])->values()->all();
    }

    /** Diffuse le nouvel état à tous les membres, et le renvoie aussi en réponse. */
    private function repondre(Salon $salon): JsonResponse
    {
        SalonMisAJour::diffuser($salon);

        return response()->json($salon->etat());
    }

    /** Membres sans signe de vie depuis plus de 60 s : retirés, et tout le monde est prévenu. */
    private function retirerLesInactifs(Salon $salon): void
    {
        if ($salon->retirerLesInactifs()) {
            SalonMisAJour::diffuser($salon);
        }
    }

    private function verifierMembre(Request $request, Salon $salon): void
    {
        abort_unless($salon->aPourMembre($request->user()), 403, 'Tu ne fais pas partie de ce salon.');
    }

    private function verifierHote(Request $request, Salon $salon): void
    {
        abort_unless($salon->estHote($request->user()), 403, 'Seul l\'hôte peut faire ça.');
    }

    private function verifierOuvert(Salon $salon): void
    {
        if ($salon->statut !== 'ouvert') {
            throw ValidationException::withMessages(['salon' => 'La partie est déjà lancée.']);
        }
    }
}
