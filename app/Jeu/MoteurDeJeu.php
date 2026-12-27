<?php

namespace App\Jeu;

use App\Models\Caisse;
use App\Models\ExemplaireArme;
use App\Models\Navire;
use App\Models\Participant;
use App\Models\Partie;
use App\Models\Salon;
use App\Models\Serie;
use App\Models\SerieDeclenchee;
use App\Models\Tir;
use App\Models\TypeBateau;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Le MOTEUR DE JEU : toutes les règles d'une partie, côté serveur.
 * Le navigateur ne fait qu'afficher ; c'est ici qu'on décide si un tir
 * est autorisé, ce qu'il touche, et qui a gagné.
 */
class MoteurDeJeu
{
    // Récompenses (premier équilibrage)
    public const CAISSE_MONNAIE = 50;
    public const CAISSE_XP = 30;
    public const VICTOIRE = ['xp' => 200, 'monnaie' => 150, 'xp_par_touche' => 10];
    public const DEFAITE = ['xp' => 50, 'monnaie' => 40, 'xp_par_touche' => 5];

    // Secondes de tolérance après l'échéance du chrono (temps de trajet de la requête)
    public const MARGE_CHRONO = 2;

    public function __construct(private Partie $partie)
    {
    }

    /* =====================================================================
     * 1. CRÉATION ET PLACEMENT
     * ===================================================================== */

    /** Crée une partie 1v1 contre l'IA. L'IA place sa flotte tout de suite. */
    public static function creerPartieContreIA(User $joueur): Partie
    {
        return DB::transaction(function () use ($joueur) {
            $partie = Partie::create(['mode' => 'ia', 'taille_grille' => 10, 'statut' => 'placement']);

            $partie->participants()->create([
                'user_id' => $joueur->id,
                'equipe' => 1,
                'ordre_tour' => 0,
                // On retient le niveau de départ pour l'écran de fin
                'effets' => ['niveau_depart' => $joueur->niveau],
            ]);
            $ia = $partie->participants()->create(['equipe' => 2, 'est_ia' => true, 'ordre_tour' => 1]);

            (new self($partie))->validerPlacement(
                $ia,
                Placement::flotteAleatoire(TypeBateau::orderBy('id')->get(), $partie->taille_grille),
                Placement::caissesAleatoires($partie->taille_grille),
            );

            return $partie;
        });
    }

    /**
     * Crée une partie en ligne depuis un salon (1v1 ou équipes NvN).
     *
     * - Grille : Partie::tailleGrillePour(joueurs par équipe) → 1v1 = 10, 2v2 = 15, 16v16 = 40.
     * - Ordre des tours : on ALTERNE les équipes → E1 joueur 1, E2 joueur 1, E1 joueur 2, E2 joueur 2…
     * - $completerAvecIa : les places vides sont prises par des IA, qui placent leur flotte tout de suite.
     */
    public static function creerPartieDepuisSalon(Salon $salon, bool $completerAvecIa = false): Partie
    {
        return DB::transaction(function () use ($salon, $completerAvecIa) {
            $partie = Partie::create([
                'salon_id' => $salon->id,
                'mode' => $salon->taille_equipe === 1 ? 'joueur' : 'equipe',
                'taille_grille' => Partie::tailleGrillePour($salon->taille_equipe),
                'statut' => 'placement',
                // Chrono de placement : passé cette heure, placement automatique (cf. placementExpire)
                'fin_placement_at' => now()->addSeconds(config('jeu.chrono.duree_placement')),
            ]);

            // Les joueurs de chaque équipe, dans l'ordre d'arrivée dans le salon (null = une IA)
            $equipes = [];
            foreach ([1, 2] as $equipe) {
                $joueurs = $salon->membres()->wherePivot('equipe', $equipe)
                    ->orderByPivot('created_at')->orderBy('users.id')->get()->all();
                while ($completerAvecIa && count($joueurs) < $salon->taille_equipe) {
                    $joueurs[] = null;
                }
                $equipes[$equipe] = $joueurs;
            }

            // Ordre alterné : 0 = E1 n°1, 1 = E2 n°1, 2 = E1 n°2, 3 = E2 n°2…
            $ordre = 0;
            $ias = [];
            for ($rang = 0; $rang < $salon->taille_equipe; $rang++) {
                foreach ([1, 2] as $equipe) {
                    $joueur = $equipes[$equipe][$rang] ?? null;
                    $participant = $partie->participants()->create([
                        'user_id' => $joueur?->id,
                        'equipe' => $equipe,
                        'est_ia' => $joueur === null,
                        'ordre_tour' => $ordre++,
                        'effets' => $joueur ? ['niveau_depart' => $joueur->niveau] : null,
                    ]);
                    if ($joueur === null) {
                        $ias[] = $participant;
                    }
                }
            }

            // Les IA placent leur flotte au hasard, sans chevaucher leurs coéquipiers
            $moteur = new self($partie);
            foreach ($ias as $ia) {
                $moteur->validerPlacement(
                    $ia,
                    Placement::flotteAleatoire(TypeBateau::orderBy('id')->get(), $partie->taille_grille, $moteur->casesDesNaviresDeLEquipe($ia->equipe)),
                    Placement::caissesAleatoires($partie->taille_grille, $moteur->caissesDeLEquipe($ia->equipe)),
                );
            }

            $salon->update(['statut' => 'en_partie']);
            Salon::changerPresence($partie->participants()->whereNotNull('user_id')->pluck('user_id')->all(), 'en_partie');

            return $partie;
        });
    }

    /** Crée un duel entre deux joueurs qui cherchaient un adversaire, sans salon. Le sort décide qui commence. */
    public static function creerDuel(User ...$joueurs): Partie
    {
        return DB::transaction(function () use ($joueurs) {
            $partie = Partie::create([
                'mode' => 'joueur',
                'taille_grille' => Partie::tailleGrillePour(1),
                'statut' => 'placement',
                'fin_placement_at' => now()->addSeconds(config('jeu.chrono.duree_placement')),
            ]);

            shuffle($joueurs);
            foreach ($joueurs as $ordre => $joueur) {
                $partie->participants()->create([
                    'user_id' => $joueur->id,
                    'equipe' => $ordre + 1,
                    'ordre_tour' => $ordre,
                    'effets' => ['niveau_depart' => $joueur->niveau],
                ]);
            }
            Salon::changerPresence(array_column($joueurs, 'id'), 'en_partie');

            return $partie;
        });
    }

    /**
     * Enregistre la flotte et les caisses d'un participant.
     * En équipe, la grille est COMMUNE : on refuse un navire qui chevauche celui d'un coéquipier.
     * Renvoie les événements des IA si la partie démarre et qu'une IA joue en premier.
     */
    public function validerPlacement(Participant $participant, array $navires, array $caisses): array
    {
        return DB::transaction(function () use ($participant, $navires, $caisses) {
            // Verrou : deux coéquipiers qui valident en même temps ne peuvent pas se chevaucher
            $this->partie = Partie::lockForUpdate()->findOrFail($this->partie->id);
            $participant->refresh();

            if ($this->partie->statut !== 'placement' || $participant->placement_valide) {
                throw ValidationException::withMessages(['placement' => 'Le placement est déjà validé.']);
            }

            Placement::verifier(
                $navires,
                $caisses,
                $this->partie->taille_grille,
                TypeBateau::all(),
                $this->casesDesNaviresDeLEquipe($participant->equipe),
                $this->caissesDeLEquipe($participant->equipe),
            );

            // Les bateaux achetés remplacent ceux du même type : [type_bateau_id => Bateau]
            $bateaux = $participant->user?->bateaux()->get()->keyBy('type_bateau_id');

            foreach ($navires as $navire) {
                $cree = $participant->navires()->create([
                    'type_bateau_id' => $navire['type_bateau_id'],
                    'bateau_id' => $bateaux?->get($navire['type_bateau_id'])?->id,
                    'x' => $navire['x'],
                    'y' => $navire['y'],
                    'orientation' => $navire['orientation'],
                    // EMBARQUER : l'arme que le joueur a équipée sur ce type de bateau
                    'exemplaire_arme_id' => $participant->user_id
                        ? ExemplaireArme::where('user_id', $participant->user_id)
                            ->where('type_bateau_equipe_id', $navire['type_bateau_id'])->value('id')
                        : null,
                ]);
                // Cuirassé et porte-avions de la boutique : l'arme commence déjà chargée, en partie ou en entier
                if ($cree->bateau && $cree->exemplaireArme) {
                    $cree->update(['compteur_recharge' => ceil($cree->rechargeTirs() * $cree->bateau->charge_depart / 100)]);
                }
            }

            foreach ($caisses as $caisse) {
                $participant->caissesPosees()->create([
                    'equipe_cible' => $this->equipeAdverse($participant),
                    'x' => $caisse['x'],
                    'y' => $caisse['y'],
                    'gain_monnaie' => self::CAISSE_MONNAIE,
                    'gain_xp' => self::CAISSE_XP,
                ]);
            }

            $participant->update(['placement_valide' => true]);
            $this->cacheNavires = [];

            // Quand tout le monde a validé, la partie commence
            if ($this->partie->participants()->where('placement_valide', false)->doesntExist()) {
                $this->partie->update(['statut' => 'en_cours', 'numero_tour' => 1, 'debut_at' => now(), 'fin_placement_at' => null]);
                // Point de départ du « signe de vie » : le placement a pu durer plus d'une minute
                $this->partie->participants()->where('est_ia', false)->update(['derniere_activite_at' => now()]);

                // Rare : si c'est une IA qui ouvre le feu, elle joue tout de suite
                $evenements = $this->faireJouerLesIA();
                $this->debutDeTour(); // chrono du premier tour

                return $evenements;
            }

            return [];
        });
    }

    /**
     * Le CHRONO DE PLACEMENT est écoulé : chaque joueur qui n'a pas validé reçoit
     * une flotte et des caisses au hasard (valides, sans chevaucher ses coéquipiers),
     * puis la partie démarre (validerPlacement s'en charge quand le dernier est placé).
     *
     * Même principe que tempsEcoule() : le SERVEUR vérifie l'heure, et le verrou
     * (lockForUpdate) rend l'appel IDEMPOTENT. Si deux navigateurs appellent en même
     * temps, le 2e attend, relit la partie, voit qu'elle n'est plus en placement → refus.
     *
     * Renvoie ['places' => participants placés automatiquement, 'evenements' => tirs des IA].
     */
    public function placementExpire(): array
    {
        return DB::transaction(function () {
            $this->partie = Partie::lockForUpdate()->findOrFail($this->partie->id);

            if ($this->partie->statut !== 'placement' || $this->partie->fin_placement_at === null) {
                throw ValidationException::withMessages(['chrono' => 'Pas de chrono de placement dans cette partie.']);
            }
            if (now()->lessThan($this->partie->fin_placement_at)) {
                throw ValidationException::withMessages(['chrono' => 'Le temps de placement n\'est pas encore écoulé.']);
            }

            $places = [];
            $evenements = [];
            $types = TypeBateau::orderBy('id')->get();
            foreach ($this->partie->participants()->where('placement_valide', false)->orderBy('ordre_tour')->get() as $retardataire) {
                // Pour l'écran de bataille : « ta flotte a été placée automatiquement »
                $retardataire->definirEffet('placement_auto', true);
                $retardataire->save();

                // Mêmes outils que l'IA : on évite les navires et les caisses des coéquipiers
                $evenements = $this->validerPlacement(
                    $retardataire,
                    Placement::flotteAleatoire($types, $this->partie->taille_grille, $this->casesDesNaviresDeLEquipe($retardataire->equipe)),
                    Placement::caissesAleatoires($this->partie->taille_grille, $this->caissesDeLEquipe($retardataire->equipe)),
                );
                $places[] = $retardataire;
            }

            // Le dernier placement a démarré la partie (et lancé le chrono du premier tour)
            return ['places' => $places, 'evenements' => $evenements];
        });
    }

    /** Cases ["x,y" => true] déjà occupées par les navires d'une équipe (sa grille commune). */
    public function casesDesNaviresDeLEquipe(int $equipe): array
    {
        $cases = [];
        foreach ($this->naviresFrais($equipe) as $navire) {
            foreach ($navire->cases() as [$x, $y]) {
                $cases["$x,$y"] = true;
            }
        }

        return $cases;
    }

    /** Cases ["x,y" => true] où l'équipe a déjà posé une caisse (sur la grille adverse). */
    public function caissesDeLEquipe(int $equipe): array
    {
        return Caisse::whereHas('poseur', fn ($q) => $q->where('partie_id', $this->partie->id)->where('equipe', $equipe))
            ->get(['x', 'y'])->mapWithKeys(fn ($c) => ["{$c->x},{$c->y}" => true])->all();
    }

    /** Navires d'une équipe lus en base (sans le cache : ils changent pendant le placement). */
    private function naviresFrais(int $equipe): Collection
    {
        return Navire::with('typeBateau')
            ->whereHas('participant', fn ($q) => $q->where('partie_id', $this->partie->id)->where('equipe', $equipe))
            ->get();
    }

    /* =====================================================================
     * 2. TOURS
     * ===================================================================== */

    /** À qui de jouer ? Chacun son tour, dans l'ordre de "ordre_tour". */
    public function participantActif(): Participant
    {
        $participants = $this->partie->participants()->orderBy('ordre_tour')->get();

        return $participants[($this->partie->numero_tour - 1) % $participants->count()];
    }

    public function equipeAdverse(Participant $participant): int
    {
        return $participant->equipe === 1 ? 2 : 1;
    }

    /* =====================================================================
     * 3. TIRS
     * ===================================================================== */

    /**
     * Le joueur tire sur (x, y). Ensuite, si c'est au tour d'une IA, elle joue.
     * Renvoie la liste des événements (pour l'affichage et les animations).
     */
    public function jouerTour(Participant $joueur, int $x, int $y): array
    {
        return DB::transaction(function () use ($joueur, $x, $y) {
            // On verrouille la partie : deux clics rapides ne peuvent pas jouer deux fois
            $this->partie = Partie::lockForUpdate()->findOrFail($this->partie->id);

            $evenements = $this->tirer($joueur, $x, $y);
            $joueur->signeDeVie(); // il a tiré : il est bien là

            $evenements = array_merge($evenements, $this->faireJouerLesIA());
            $this->debutDeTour(); // nouveau tour (ou tir bonus) : on relance le chrono

            return $evenements;
        });
    }

    /* =====================================================================
     * 2 bis. CHRONO DE TOUR (cf. obsidian/Chrono et déconnexion.md)
     * ===================================================================== */

    /**
     * Le serveur est la SEULE horloge qui compte : il enregistre l'échéance du tour
     * (parties.fin_tour_at). Le navigateur ne fait qu'afficher le compte à rebours.
     *
     * Appelé après CHAQUE changement de joueur actif : premier tour, tir normal,
     * tir bonus, tour passé. À ce moment, le joueur actif est forcément un humain
     * (les IA ont déjà joué dans la même requête).
     */
    private function debutDeTour(): void
    {
        // Contre l'IA (ou partie finie) : pas de chrono, personne n'attend après nous
        if ($this->partie->mode === 'ia' || $this->partie->statut !== 'en_cours') {
            $this->partie->update(['fin_tour_at' => null]);

            return;
        }

        $actif = $this->participantActif();

        // Série « Pression » subie : chrono réduit pendant quelques tours
        $secondes = config('jeu.chrono.duree_tour');
        if ($actif->effet('chrono_reduit') > 0) {
            $secondes = config('jeu.chrono.duree_tour_reduite');
            $actif->definirEffet('chrono_reduit', $actif->effet('chrono_reduit') - 1);
        }
        $actif->definirEffet('chrono_du_tour', $secondes); // pour dessiner la barre (durée totale)

        // Brouillage radar terminé : on révèle les résultats masqués
        if ($actif->effet('brouillage') === 0 && $actif->effet('tirs_brouilles', [])) {
            $actif->definirEffet('tirs_brouilles', []);
            // ... et les cases révélées pendant le brouillage
            $actif->definirEffet('revelees', array_map(
                fn (array $case) => array_diff_key($case, ['brouille' => true]),
                $actif->effet('revelees', []),
            ));
        }
        $actif->save();

        $this->partie->update(['fin_tour_at' => now()->addSeconds($secondes)]);
    }

    /**
     * Le temps du joueur actif est écoulé : son tour passe.
     * N'importe quel participant peut le demander (POST /parties/{id}/temps-ecoule),
     * mais c'est le SERVEUR qui vérifie l'heure.
     *
     * IDEMPOTENT : la partie est verrouillée (lockForUpdate). Si deux navigateurs
     * appellent en même temps, le 2e attend le verrou, puis voit la NOUVELLE échéance
     * (pas encore passée) → refus, rien ne change. Un seul tour est passé.
     */
    public function tempsEcoule(): array
    {
        return DB::transaction(function () {
            $this->partie = Partie::lockForUpdate()->findOrFail($this->partie->id);

            if ($this->partie->statut !== 'en_cours' || $this->partie->fin_tour_at === null) {
                throw ValidationException::withMessages(['chrono' => 'Pas de chrono dans cette partie.']);
            }
            if (now()->lessThan($this->partie->fin_tour_at)) {
                throw ValidationException::withMessages(['chrono' => 'Le temps n\'est pas encore écoulé.']);
            }

            $actif = $this->participantActif();
            $actif->tours_manques++;        // 3 tours manqués d'affilée = déconnecté
            $actif->serie_en_cours = 0;     // ne pas tirer casse la série
            $actif->definirEffet('tirs_bonus', 0); // les tirs bonus sont perdus
            $actif->save();

            $evenements = [[
                'type' => 'tour_passe',
                'equipe' => $actif->equipe,
                'tireur' => self::nomDe($actif),
                'participantId' => $actif->id,
                'toursManques' => $actif->tours_manques,
            ]];

            $this->partie->increment('numero_tour');
            $evenements = array_merge($evenements, $this->faireJouerLesIA());
            $this->debutDeTour();

            return $evenements;
        });
    }

    /** Tant que c'est au tour d'une IA, elle joue. Renvoie leurs événements. */
    public function faireJouerLesIA(): array
    {
        $evenements = [];
        while ($this->partie->statut === 'en_cours' && $this->participantActif()->est_ia) {
            $ia = $this->participantActif();
            [$iaX, $iaY] = IntelligenceArtificielle::choisirCase($ia, $this);
            $evenements = array_merge($evenements, $this->tirer($ia, $iaX, $iaY));
        }

        return $evenements;
    }

    /** Un tir (normal ou arme spéciale) d'un participant. */
    public function tirer(Participant $tireur, int $x, int $y): array
    {
        $taille = $this->partie->taille_grille;
        $cible = $this->equipeAdverse($tireur);

        // --- Vérifications : on ne fait jamais confiance au navigateur ---
        if ($this->partie->statut !== 'en_cours') {
            throw ValidationException::withMessages(['tir' => 'La partie n\'est pas en cours.']);
        }
        if ($this->participantActif()->id !== $tireur->id) {
            throw ValidationException::withMessages(['tir' => 'Ce n\'est pas ton tour.']);
        }
        // Chrono : un tir qui arrive après l'échéance est refusé (petite marge pour le trajet réseau).
        // Pas pour une IA : elle joue juste après un tour manqué, quand l'ancienne échéance est encore en place.
        if (! $tireur->est_ia && $this->partie->fin_tour_at && now()->greaterThan($this->partie->fin_tour_at->copy()->addSeconds(self::MARGE_CHRONO))) {
            throw ValidationException::withMessages(['tir' => 'Temps écoulé : ton tour est passé.']);
        }
        if (! Placement::dansLaGrille($x, $y, $taille)) {
            throw ValidationException::withMessages(['tir' => 'Case hors de la grille.']);
        }
        $dejaVisees = $this->casesVisees($tireur->equipe);
        if (isset($dejaVisees["$x,$y"])) {
            throw ValidationException::withMessages(['tir' => 'Case déjà visée.']);
        }

        $evenements = [];
        $navireArme = $this->armePrete($tireur);
        // Brouillage radar subi : les résultats de CE tir seront cachés au tireur
        $brouille = $tireur->effet('brouillage') > 0;

        if ($navireArme) {
            // --- Arme spéciale : elle se déclenche automatiquement ---
            $arme = $navireArme->exemplaireArme->arme;
            $effet = $arme->effet === 'torpille'
                ? ['tirs' => [$this->trajectoireTorpille($cible, $x, $y, $dejaVisees)], 'revele' => [], 'bonus' => 0]
                : ArmesSpeciales::cases($arme->effet, $x, $y, $taille);

            $navireArme->update(['compteur_recharge' => 0]);
            $evenements[] = ['type' => 'arme', 'equipe' => $tireur->equipe, 'tireur' => self::nomDe($tireur), 'nom' => $arme->nom, 'navire' => $navireArme->typeBateau->nom];
            $typeTir = 'arme';
            $armeId = $arme->id;
        } else {
            $effet = ['tirs' => [[$x, $y]], 'revele' => [], 'bonus' => 0];
            $typeTir = 'normal';
            $armeId = null;
            $this->rechargerArmes($tireur);
        }

        // --- Les tirs ---
        $reussi = false;
        foreach ($effet['tirs'] as [$tx, $ty]) {
            if (isset($dejaVisees["$tx,$ty"])) {
                continue; // une arme ne retire pas sur une case déjà visée
            }
            $dejaVisees["$tx,$ty"] = true;
            $evenement = $this->tirerCase($tireur, $cible, $tx, $ty, $typeTir, $armeId);
            if ($brouille) {
                $evenement['brouille'] = true;
                $tireur->definirEffet('tirs_brouilles', [...$tireur->effet('tirs_brouilles', []), $evenement['tirId']]);
            }
            unset($evenement['tirId']);
            $evenements[] = $evenement;
            // Toucher un navire OU ramasser une caisse ne casse pas la série
            $reussi = $reussi || $evenement['resultat'] !== 'rate';
        }

        // --- Révélations (sonar, fusée éclairante) ---
        if ($effet['revele']) {
            $this->reveler($tireur, $cible, $effet['revele'], $brouille);
            $evenements[] = ['type' => 'revelation', 'equipe' => $tireur->equipe, 'cases' => $effet['revele'], 'brouille' => $brouille];
        }
        if ($effet['bonus']) {
            $tireur->definirEffet('tirs_bonus', $tireur->effet('tirs_bonus') + $effet['bonus']);
        }

        // --- Série de tirs (une action = un maillon de la série, même avec une arme) ---
        if ($reussi) {
            $tireur->serie_en_cours++;
            $tireur->meilleure_serie = max($tireur->meilleure_serie, $tireur->serie_en_cours);
            if (! $tireur->est_ia) {
                $series = $this->verifierSeries($tireur, $cible);
                // Brouillé : la série débloquée ne doit pas trahir qu'il a touché
                $evenements = array_merge($evenements, array_map(fn ($e) => $e + ['brouille' => $brouille], $series));
            }
        } else {
            $tireur->serie_en_cours = 0;
        }
        if ($brouille) {
            $tireur->definirEffet('brouillage', $tireur->effet('brouillage') - 1); // un tir brouillé de moins
        }
        $tireur->save();

        // --- Fin de partie ? ---
        if ($this->flotteCoulee($cible)) {
            $this->terminer($tireur->equipe);
            $evenements[] = ['type' => 'fin', 'equipe_gagnante' => $tireur->equipe];

            return $evenements;
        }

        // --- Tour suivant (sauf s'il reste des tirs bonus) ---
        if ($tireur->effet('tirs_bonus') > 0) {
            $tireur->definirEffet('tirs_bonus', $tireur->effet('tirs_bonus') - 1);
            $tireur->save();
            // Brouillé : le nombre de tirs bonus trahirait un Barrage (série) débloqué : masqué au tireur
            $evenements[] = ['type' => 'tir_bonus', 'equipe' => $tireur->equipe, 'tireur' => self::nomDe($tireur), 'restants' => $tireur->effet('tirs_bonus'), 'brouille' => $brouille];
        } else {
            $this->partie->increment('numero_tour');
        }

        return $evenements;
    }

    /** Résout un tir sur une seule case : eau, navire, caisse. */
    private function tirerCase(Participant $tireur, int $cible, int $x, int $y, string $typeTir, ?int $armeId): array
    {
        $navire = $this->navireEn($cible, $x, $y);
        $caisse = Caisse::where('equipe_cible', $cible)->where('x', $x)->where('y', $y)
            ->whereNull('recupere_par_id')
            // Une caisse ne se ramasse que par l'équipe qui l'a posée (cf. règle des caisses),
            // et seulement dans CETTE partie : sans le filtre partie_id, on ramassait les caisses
            // oubliées d'autres parties posées aux mêmes coordonnées.
            ->whereHas('poseur', fn ($q) => $q->where('partie_id', $this->partie->id)->where('equipe', $tireur->equipe))
            ->first();

        $resultat = $navire ? 'touche' : ($caisse ? 'caisse' : 'rate');

        $tir = $tireur->tirs()->create([
            'navire_touche_id' => $navire?->id,
            'arme_id' => $armeId,
            'equipe_cible' => $cible,
            'x' => $x,
            'y' => $y,
            'resultat' => $resultat,
            'type_tir' => $typeTir,
            'numero_tour' => $this->partie->numero_tour,
        ]);

        $evenement = ['type' => 'tir', 'equipe' => $tireur->equipe, 'tireur' => self::nomDe($tireur), 'x' => $x, 'y' => $y, 'resultat' => $resultat, 'caisse' => (bool) $caisse, 'tirId' => $tir->id];

        // Statistiques : chaque case visée compte comme un tir (la précision reste <= 100 %)
        $tireur->nb_tirs++;

        if ($navire) {
            $tireur->nb_touches++;
            // Coulé quand toutes ses cases ont été touchées
            if (Tir::where('navire_touche_id', $navire->id)->count() >= $navire->typeBateau->taille) {
                $navire->update(['est_coule' => true]);
                $tir->update(['resultat' => 'coule']);
                $evenement['resultat'] = 'coule';
                $evenement['navire'] = self::decrireNavire($navire);
            }
        }

        if ($caisse) {
            $this->ramasserCaisse($tireur, $caisse);
        }

        return $evenement;
    }

    /** Les gains d'une caisse sont donnés IMMÉDIATEMENT (cahier des charges). */
    private function ramasserCaisse(Participant $tireur, Caisse $caisse): void
    {
        $caisse->update(['recupere_par_id' => $tireur->id]);
        $tireur->monnaie_gagnee += $caisse->gain_monnaie;
        $tireur->xp_gagne += $caisse->gain_xp;

        if ($tireur->user) {
            $tireur->user->increment('monnaie', $caisse->gain_monnaie);
            $this->donnerXp($tireur, $caisse->gain_xp);
        }
    }

    /** Donne l'XP au joueur, et note dans son butin les pièces des niveaux passés (penser à save() ensuite). */
    private function donnerXp(Participant $participant, int $xp): void
    {
        $niveau = $participant->user->niveau;
        $prime = User::primeDeNiveaux($niveau, $participant->user->gagnerXp($xp));

        $participant->monnaie_gagnee += $prime;
        $participant->definirEffet('prime_niveaux', $participant->effet('prime_niveaux') + $prime);
    }

    /* =====================================================================
     * 4. ARMES SPÉCIALES (recharge par décompte de tirs normaux)
     * ===================================================================== */

    /** Le premier navire (encore à flot) dont l'arme est chargée. */
    public function armePrete(Participant $participant): ?Navire
    {
        return $participant->navires()->with('exemplaireArme.arme', 'typeBateau', 'bateau')
            ->where('est_coule', false)->whereNotNull('exemplaire_arme_id')->orderBy('id')->get()
            ->first(fn (Navire $n) => $n->compteur_recharge >= $n->rechargeTirs());
    }

    /** Chaque tir normal fait avancer le compteur des armes des navires à flot. */
    private function rechargerArmes(Participant $participant): void
    {
        $participant->navires()->with('exemplaireArme.arme', 'bateau')
            ->where('est_coule', false)->whereNotNull('exemplaire_arme_id')->get()
            ->each(function (Navire $n) {
                if ($n->compteur_recharge < $n->rechargeTirs()) {
                    $n->increment('compteur_recharge');
                }
            });
    }

    /** La torpille part du bord gauche sur la ligne visée et touche le premier navire. */
    private function trajectoireTorpille(int $cible, int $x, int $y, array $dejaVisees): array
    {
        for ($cx = 0; $cx < $this->partie->taille_grille; $cx++) {
            if (! isset($dejaVisees["$cx,$y"]) && $this->navireEn($cible, $cx, $y)) {
                return [$cx, $y];
            }
        }

        return [$x, $y]; // aucun navire sur la ligne : tir normal sur la case visée
    }

    /* =====================================================================
     * 5. SÉRIES DE TIRS (scorestreaks)
     * ===================================================================== */

    private function verifierSeries(Participant $tireur, int $cible): array
    {
        $evenements = [];

        foreach (Serie::where('tirs_requis', $tireur->serie_en_cours)->get() as $serie) {
            SerieDeclenchee::create([
                'participant_id' => $tireur->id,
                'serie_id' => $serie->id,
                'numero_tour' => $this->partie->numero_tour,
            ]);
            $evenement = ['type' => 'serie', 'equipe' => $tireur->equipe, 'tireur' => self::nomDe($tireur), 'nom' => $serie->nom, 'description' => $serie->description];

            switch ($serie->effet) {
                case 'revele_3x3': // Éclaireurs : une zone 3×3 au hasard parmi les cases pas encore visées
                    $libres = $this->casesLibres($tireur->equipe);
                    if (! $libres) {
                        break;
                    }
                    [$cx, $cy] = $libres[array_rand($libres)];
                    $zone = array_values(array_filter(ArmesSpeciales::zone($cx, $cy, 1), fn ($c) => Placement::dansLaGrille($c[0], $c[1], $this->partie->taille_grille)));
                    // Débloquée par un tir brouillé : le tireur ne verra la zone qu'après le brouillage
                    $this->reveler($tireur, $cible, $zone, $tireur->effet('brouillage') > 0);
                    $evenement['cases'] = $zone;
                    break;

                case 'tir_triple': // Barrage : 3 tirs gratuits
                    $tireur->definirEffet('tirs_bonus', $tireur->effet('tirs_bonus') + 3);
                    break;

                // Brouillage radar : l'adversaire ne voit pas le résultat de ses 2 prochains tirs.
                // Pression : en ligne, son chrono passe à 10 s pendant 3 tours.
                // Contre l'IA, ces deux séries « aveuglent » l'IA : elle tire au hasard.
                case 'brouillage':
                case 'chrono_reduit':
                    $duree = $serie->effet === 'brouillage' ? 2 : 3;
                    $this->partie->participants()->where('equipe', $cible)->get()
                        ->each(function (Participant $adversaire) use ($duree, $serie) {
                            $cle = $adversaire->est_ia ? 'ia_aveugle' : $serie->effet;
                            $adversaire->definirEffet($cle, $adversaire->effet($cle) + $duree);
                            $adversaire->save();
                        });
                    break;
            }

            $evenements[] = $evenement;
        }

        return $evenements;
    }

    /* =====================================================================
     * 6. FIN DE PARTIE
     * ===================================================================== */

    private function flotteCoulee(int $equipe): bool
    {
        return Navire::whereHas('participant', fn ($q) => $q->where('partie_id', $this->partie->id)->where('equipe', $equipe))
            ->where('est_coule', false)->doesntExist();
    }

    /**
     * Abandon : défaite pour l'équipe du joueur, victoire pour l'autre équipe.
     * En équipe, un abandon fait perdre toute l'équipe (on ne peut pas jouer à sa place).
     */
    public function abandonner(Participant $joueur): void
    {
        DB::transaction(function () use ($joueur) {
            $this->partie = Partie::lockForUpdate()->findOrFail($this->partie->id);
            if ($this->partie->statut === 'terminee') {
                throw ValidationException::withMessages(['partie' => 'La partie est déjà terminée.']);
            }

            $joueur->definirEffet('abandon', true); // pour l'écran de fin
            $joueur->save();
            $this->terminer($this->equipeAdverse($joueur));
        });
    }

    /**
     * L'équipe adverse peut-elle être déclarée forfait ? Oui si TOUS ses membres
     * sont des humains déconnectés (une IA ne se déconnecte jamais).
     * Renvoie ['possible' => bool, 'possibleA' => Carbon|null] : possibleA = le moment
     * où ce sera possible si personne ne revient (pour le compte à rebours affiché).
     */
    public function forfaitPossible(int $equipeAdverse): array
    {
        $adversaires = $this->partie->participants()->where('equipe', $equipeAdverse)->get();

        if ($this->partie->mode === 'ia' || $this->partie->statut !== 'en_cours' || $adversaires->contains('est_ia', true)) {
            return ['possible' => false, 'possibleA' => null];
        }

        return [
            'possible' => $adversaires->every(fn (Participant $p) => $p->estDeconnecte()),
            // Le dernier à « expirer » décide
            'possibleA' => $adversaires->map(fn (Participant $p) => $p->deconnecteA())->max(),
        ];
    }

    /**
     * Victoire par FORFAIT : réclamée par un joueur dont tous les adversaires sont déconnectés.
     * Vérifié côté serveur (verrou, comme pour l'abandon), puis récompenses normales.
     */
    public function reclamerForfait(Participant $joueur): void
    {
        DB::transaction(function () use ($joueur) {
            $this->partie = Partie::lockForUpdate()->findOrFail($this->partie->id);
            $equipeAdverse = $this->equipeAdverse($joueur);

            if (! $this->forfaitPossible($equipeAdverse)['possible']) {
                throw ValidationException::withMessages(['forfait' => 'Ton adversaire est encore là : impossible de réclamer la victoire.']);
            }

            // Pour l'écran de fin : « X a été déclaré forfait »
            $this->partie->participants()->where('equipe', $equipeAdverse)->get()->each(function (Participant $p) {
                $p->definirEffet('forfait', true);
                $p->save();
            });
            $this->terminer($joueur->equipe);
        });
    }

    /**
     * PARTIE ABANDONNÉE : TOUS les humains sont partis (aucun signe de vie depuis plus de
     * 5 minutes, config jeu.deconnexion.delai_abandon). Sans ça, la commande planifiée ferait
     * passer un tour par minute… à l'infini. La partie se termine SANS VAINQUEUR :
     * equipe_gagnante reste null, personne ne gagne ni ne perd de récompense.
     *
     * Appelée par la commande planifiée parties:verifier-chronos. Verrou : pas de conflit
     * avec un joueur qui reviendrait tirer au même moment. Renvoie true si la partie a été close.
     */
    public function terminerSiAbandonnee(): bool
    {
        return DB::transaction(function () {
            $this->partie = Partie::lockForUpdate()->findOrFail($this->partie->id);
            // Contre l'IA, pas de heartbeat : on ne sait pas si le joueur est là
            if ($this->partie->statut !== 'en_cours' || $this->partie->mode === 'ia') {
                return false;
            }

            $limite = now()->subSeconds(config('jeu.deconnexion.delai_abandon'));
            $humains = $this->partie->participants()->where('est_ia', false)->get();
            $tousPartis = $humains->every(fn (Participant $p) => ($p->derniere_activite_at ?? $p->created_at)->lessThan($limite));
            if (! $tousPartis) {
                return false;
            }

            $this->cloturer(null);

            return true;
        });
    }

    private function terminer(int $equipeGagnante): void
    {
        $this->cloturer($equipeGagnante);
        Classement::compter($this->partie, $equipeGagnante);

        foreach ($this->partie->participants()->whereNotNull('user_id')->with('user')->get() as $participant) {
            $bareme = $participant->equipe === $equipeGagnante ? self::VICTOIRE : self::DEFAITE;
            $xp = $bareme['xp'] + $bareme['xp_par_touche'] * $participant->nb_touches;

            $participant->increment('xp_gagne', $xp);
            $participant->increment('monnaie_gagnee', $bareme['monnaie']);
            $participant->user->increment('monnaie', $bareme['monnaie']);
            $this->donnerXp($participant, $xp);
            $participant->save();
        }
    }

    /**
     * Clôt la partie : statut « terminee », plus de chrono. $equipeGagnante = null : sans vainqueur.
     * Partie en ligne : le salon se rouvre pour une revanche, les joueurs ne sont plus « en partie ».
     */
    private function cloturer(?int $equipeGagnante): void
    {
        $this->partie->update(['statut' => 'terminee', 'equipe_gagnante' => $equipeGagnante, 'fin_at' => now(), 'fin_tour_at' => null, 'fin_placement_at' => null]);

        $this->partie->salon?->rouvrir();
        Salon::changerPresence($this->partie->participants()->whereNotNull('user_id')->pluck('user_id')->all(), 'en_ligne');
    }

    /* =====================================================================
     * 7. OUTILS
     * ===================================================================== */

    /** Navires d'une équipe, avec la liste de leurs cases (mis en cache pour la requête). */
    private array $cacheNavires = [];

    public function navires(int $equipe): Collection
    {
        return $this->cacheNavires[$equipe] ??= Navire::with('typeBateau', 'exemplaireArme.arme')
            ->whereHas('participant', fn ($q) => $q->where('partie_id', $this->partie->id)->where('equipe', $equipe))
            ->get();
    }

    public function navireEn(int $equipe, int $x, int $y): ?Navire
    {
        return $this->navires($equipe)->first(fn (Navire $n) => in_array([$x, $y], $n->cases()));
    }

    /** Cases déjà visées PAR une équipe : ["x,y" => true]. */
    public function casesVisees(int $equipeTireur): array
    {
        return Tir::whereHas('participant', fn ($q) => $q->where('partie_id', $this->partie->id)->where('equipe', $equipeTireur))
            ->get(['x', 'y'])->mapWithKeys(fn ($t) => ["{$t->x},{$t->y}" => true])->all();
    }

    /** Cases pas encore visées par une équipe : [[x, y], ...]. */
    public function casesLibres(int $equipeTireur): array
    {
        $visees = $this->casesVisees($equipeTireur);
        $libres = [];
        for ($y = 0; $y < $this->partie->taille_grille; $y++) {
            for ($x = 0; $x < $this->partie->taille_grille; $x++) {
                if (! isset($visees["$x,$y"])) {
                    $libres[] = [$x, $y];
                }
            }
        }

        return $libres;
    }

    /**
     * Mémorise des cases révélées (présence d'un navire ou non) pour ce participant.
     * $brouille = révélées pendant un brouillage radar : cachées AU TIREUR jusqu'à la fin
     * du brouillage (ses coéquipiers, eux, les voient tout de suite).
     */
    private function reveler(Participant $participant, int $cible, array $cases, bool $brouille = false): void
    {
        $revelees = $participant->effet('revelees', []);
        foreach ($cases as [$x, $y]) {
            $revelees["$x,$y"] = ['x' => $x, 'y' => $y, 'occupe' => (bool) $this->navireEn($cible, $x, $y)] + ($brouille ? ['brouille' => true] : []);
        }
        $participant->definirEffet('revelees', $revelees);
    }

    /** Le nom affiché d'un participant : son pseudo, ou « IA » (« IA 3 » s'il y en a plusieurs). */
    public static function nomDe(Participant $participant): string
    {
        if ($participant->user_id) {
            return $participant->user->pseudo;
        }

        return $participant->partie->mode === 'ia' ? 'IA' : 'IA '.($participant->ordre_tour + 1);
    }

    /**
     * Ce que le tireur BROUILLÉ a le droit de voir de ses propres événements :
     * pas le résultat de ses tirs (« brouille »), ni les séries qu'ils ont débloquées,
     * ni le nombre de tirs bonus, ni les cases révélées.
     * (Les autres joueurs reçoivent les vrais résultats par TirEffectue.)
     */
    public static function masquerTirsBrouilles(array $evenements): array
    {
        $visibles = [];
        foreach ($evenements as $evenement) {
            if (! ($evenement['brouille'] ?? false)) {
                $visibles[] = $evenement;
            } elseif ($evenement['type'] === 'tir') {
                $visibles[] = ['resultat' => 'brouille', 'caisse' => false] + array_diff_key($evenement, ['navire' => 1, 'resultat' => 1, 'caisse' => 1]);
            } elseif ($evenement['type'] === 'tir_bonus') {
                $visibles[] = ['restants' => null] + $evenement; // il rejoue, mais combien de fois : mystère
            } elseif ($evenement['type'] === 'revelation') {
                $visibles[] = ['cases' => []] + $evenement; // la zone n'est montrée qu'après le brouillage
            }
            // une série débloquée par un tir brouillé : on ne l'annonce pas
        }

        return $visibles;
    }

    public static function decrireNavire(Navire $navire): array
    {
        return [
            'nom' => $navire->typeBateau->nom,
            'taille' => $navire->typeBateau->taille,
            'x' => $navire->x,
            'y' => $navire->y,
            'orientation' => $navire->orientation,
            'bateau' => $navire->bateau?->nom, // acheté à la boutique : il a son propre modèle 3D
        ];
    }

    public function partie(): Partie
    {
        return $this->partie;
    }
}
