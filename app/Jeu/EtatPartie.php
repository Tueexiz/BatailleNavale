<?php

namespace App\Jeu;

use App\Models\Caisse;
use App\Models\Navire;
use App\Models\Participant;
use App\Models\Serie;
use App\Models\Tir;

/**
 * Ce que le navigateur a le droit de voir d'une partie, du point de vue d'un participant.
 * Important : on n'envoie JAMAIS la position des navires ennemis non coulés,
 * sinon un joueur pourrait tricher en lisant le JSON.
 */
class EtatPartie
{
    public static function pour(Participant $moi): array
    {
        $partie = $moi->partie;
        $moteur = new MoteurDeJeu($partie);
        $adverse = $moteur->equipeAdverse($moi);

        $tirsSur = fn (int $equipeCible) => Tir::whereHas('participant', fn ($q) => $q->where('partie_id', $partie->id))
            ->where('equipe_cible', $equipeCible)->orderBy('id')->get(['id', 'participant_id', 'navire_touche_id', 'x', 'y', 'resultat']);

        // BROUILLAGE RADAR : les résultats de mes tirs brouillés sont masqués ICI, côté serveur.
        // Le navigateur reçoit « brouille » à la place de touché / raté : même en lisant le JSON, on ne sait rien.
        $mesTirsBrouilles = Tir::whereIn('id', $moi->effet('tirs_brouilles', []))->get();
        $brouille = $mesTirsBrouilles->isNotEmpty();
        $tirsEnnemis = $tirsSur($adverse);
        // Navires coulés par un tir brouillé et caisses ramassées par un tir brouillé : cachés aussi
        $naviresCaches = $mesTirsBrouilles->where('resultat', 'coule')->pluck('navire_touche_id')->all();
        $casesBrouillees = $mesTirsBrouilles->mapWithKeys(fn ($t) => ["{$t->x},{$t->y}" => true])->all();

        $tirsAllies = $tirsSur($moi->equipe);

        $prochaineArme = $moteur->armePrete($moi);
        $actif = $partie->statut === 'en_cours' ? $moteur->participantActif() : null;
        // Navires chargés en une fois (évite une requête par participant pour « flotte coulée »)
        $participants = $partie->participants()->with('user', 'navires:id,participant_id,est_coule')->orderBy('ordre_tour')->get();

        return [
            'partie' => [
                'id' => $partie->id,
                'statut' => $partie->statut,
                'taille' => $partie->taille_grille,
                'mode' => $partie->mode, // ia | joueur | equipe
                'tour' => $partie->numero_tour,
                'monTour' => $actif?->id === $moi->id,
                // Qui doit tirer (pour afficher « Tour de Moussaillon »)
                'joueurActif' => $actif ? ['id' => $actif->id, 'nom' => MoteurDeJeu::nomDe($actif), 'equipe' => $actif->equipe] : null,
                // CHRONO : échéance du tour (en millisecondes) et durée totale du tour, null contre l'IA.
                // « maintenant » = l'heure du SERVEUR : le navigateur en déduit le décalage de son horloge.
                'finTourAt' => $partie->fin_tour_at?->getTimestampMs(),
                'dureeTour' => $partie->fin_tour_at && $actif ? $actif->effet('chrono_du_tour', config('jeu.chrono.duree_tour')) : null,
                'maintenant' => now()->getTimestampMs(),
                // Chrono de PLACEMENT (en ligne, pendant le placement seulement)
                'finPlacementAt' => $partie->statut === 'placement' ? $partie->fin_placement_at?->getTimestampMs() : null,
            ],
            // Réglages utiles au navigateur (heartbeat)
            'reglages' => [
                'dureeTourNormale' => config('jeu.chrono.duree_tour'),
                'intervallePresence' => config('jeu.deconnexion.intervalle_presence'),
                'delaiInactivite' => config('jeu.deconnexion.delai_inactivite'),
            ],
            // Tous les participants dans l'ordre des tours (infos publiques uniquement)
            'participants' => $participants->map(fn ($p) => [
                'id' => $p->id,
                'nom' => MoteurDeJeu::nomDe($p),
                'equipe' => $p->equipe,
                'estIa' => $p->est_ia,
                'grade' => $p->user?->grade()['nom'], // null pour une IA
                'placementValide' => $p->placement_valide,
                // Brouillé : un navire coulé par un de mes tirs brouillés compte encore à flot (sinon ça trahirait le tir)
                'flotteCoulee' => $p->placement_valide && $p->navires->every(fn ($n) => $n->est_coule && ! in_array($n->id, $naviresCaches)),
            ] + self::presenceDe($p))->all(),
            // Victoire par forfait : possible pour MON équipe ?
            'forfait' => self::forfait($moteur, $adverse),
            'moi' => [
                'id' => $moi->id,
                'nom' => MoteurDeJeu::nomDe($moi),
                'equipe' => $moi->equipe,
                // Brouillé : ces compteurs trahiraient mes touches, on les cache (null = « ? »)
                'serie' => $brouille ? null : $moi->serie_en_cours,
                'meilleureSerie' => $brouille ? null : $moi->meilleure_serie,
                'tirs' => $moi->nb_tirs,
                'touches' => $brouille ? null : $moi->nb_touches,
                'monnaie' => $brouille ? null : $moi->monnaie_gagnee,
                'xp' => $brouille ? null : $moi->xp_gagne,
                'tirsBonus' => $brouille ? null : $moi->effet('tirs_bonus'), // un Barrage débloqué se verrait
                // Brouillage radar : tirs encore brouillés à venir, et y a-t-il des résultats masqués ?
                'brouillage' => $moi->effet('brouillage'),
                'brouille' => $brouille,
                // Pression : tours à venir avec un chrono réduit
                'chronoReduit' => $moi->effet('chrono_reduit'),
                // Chrono de placement écoulé : ma flotte a été placée au hasard par le serveur
                'placementAuto' => (bool) $moi->effet('placement_auto', false),
            ],
            // Ma flotte : je vois tout
            'flotte' => $moi->navires()->with('typeBateau', 'exemplaireArme.arme', 'bateau')->orderBy('id')->get()
                ->map(fn ($n) => MoteurDeJeu::decrireNavire($n) + [
                    'coule' => $n->est_coule,
                    'arme' => $n->exemplaireArme ? [
                        'nom' => $n->exemplaireArme->arme->nom,
                        'recharge' => $n->rechargeTirs(),
                        'compteur' => $n->compteur_recharge,
                    ] : null,
                ])->all(),
            // En équipe : les navires de mes coéquipiers (même grille commune, même camp : je peux les voir)
            'flotteAlliee' => Navire::with('typeBateau', 'bateau')
                ->whereHas('participant', fn ($q) => $q->where('partie_id', $partie->id)->where('equipe', $moi->equipe)->where('id', '!=', $moi->id))
                ->orderBy('id')->get()
                ->map(fn ($n) => MoteurDeJeu::decrireNavire($n) + ['coule' => $n->est_coule])->all(),
            'grilleAlliee' => [
                'tirs' => $tirsAllies->map(fn ($t) => ['x' => $t->x, 'y' => $t->y, 'resultat' => $t->resultat])->all(),
            ],
            'grilleEnnemie' => [
                'tirs' => $tirsEnnemis->map(fn ($t) => [
                    'x' => $t->x,
                    'y' => $t->y,
                    'resultat' => $mesTirsBrouilles->contains('id', $t->id) ? 'brouille' : $t->resultat,
                ])->all(),
                // Seuls les navires ennemis COULÉS sont révélés (sauf coulés par un de mes tirs brouillés)
                'naviresCoules' => $moteur->navires($adverse)->where('est_coule', true)->load('bateau')
                    ->reject(fn ($n) => in_array($n->id, $naviresCaches))
                    ->map(fn ($n) => MoteurDeJeu::decrireNavire($n))->values()->all(),
                // Les caisses de mon équipe (en équipe, n'importe quel coéquipier peut les ramasser)
                'caisses' => Caisse::whereHas('poseur', fn ($q) => $q->where('partie_id', $partie->id)->where('equipe', $moi->equipe))->get()
                    ->map(fn ($c) => ['x' => $c->x, 'y' => $c->y, 'recuperee' => $c->recupere_par_id !== null && ! isset($casesBrouillees["{$c->x},{$c->y}"])])->all(),
                // Cases révélées (sonar, fusée éclairante, éclaireurs) : PARTAGÉES par toute l'équipe
                'revelees' => self::revelationsDeLEquipe($moi, $participants, $brouille),
            ],
            // Les derniers tirs des deux camps, du plus récent au plus ancien : le journal survit à un rechargement.
            // Mêmes informations que les deux grilles ci-dessus, plus le nom du tireur (déjà public).
            'historique' => $tirsEnnemis->concat($tirsAllies)->sortByDesc('id')->take(60)->map(fn ($t) => [
                'id' => $t->id,
                'x' => $t->x,
                'y' => $t->y,
                'tireur' => MoteurDeJeu::nomDe($participants->find($t->participant_id)),
                'equipe' => $participants->find($t->participant_id)->equipe,
                'resultat' => $mesTirsBrouilles->contains('id', $t->id) ? 'brouille' : $t->resultat,
            ])->values()->all(),
            'prochaineArme' => $prochaineArme?->exemplaireArme->arme->nom,
            'series' => Serie::orderBy('tirs_requis')->get(['nom', 'tirs_requis', 'description'])->toArray(),
        ];
    }

    /**
     * Les cases révélées par MOI et par mes COÉQUIPIERS (en 1v1 : seulement les miennes).
     * Si je suis brouillé, celles que j'ai révélées pendant le brouillage restent cachées.
     * Chaque participant garde ses révélations dans ses effets (effets.revelees, clé "x,y") ;
     * on les réunit ici : la grille ennemie est commune à toute l'équipe.
     */
    private static function revelationsDeLEquipe(Participant $moi, $participants, bool $brouille): array
    {
        $revelees = [];
        foreach ($participants->where('equipe', $moi->equipe) as $coequipier) {
            foreach ($coequipier->effet('revelees', []) as $cle => $case) {
                // Brouillage : je ne vois pas les cases que J'AI révélées pendant le brouillage
                if ($brouille && $coequipier->id === $moi->id && ($case['brouille'] ?? false)) {
                    continue;
                }
                // La clé "x,y" évite les doublons si deux coéquipiers ont révélé la même case
                $revelees[$cle] = ['x' => $case['x'], 'y' => $case['y'], 'occupe' => $case['occupe']];
            }
        }

        return array_values($revelees);
    }

    /**
     * Réponse du heartbeat (POST /parties/{id}/presence) : seulement la présence
     * de chacun et le forfait, pour ne pas renvoyer tout l'état toutes les 15 s.
     */
    public static function presence(Participant $moi): array
    {
        $moteur = new MoteurDeJeu($moi->partie);

        return [
            'participants' => $moi->partie->participants()->orderBy('ordre_tour')->get()
                ->map(fn ($p) => ['id' => $p->id] + self::presenceDe($p))->all(),
            'forfait' => self::forfait($moteur, $moteur->equipeAdverse($moi)),
            'maintenant' => now()->getTimestampMs(),
        ];
    }

    /** Infos publiques de présence d'un participant (dates en millisecondes). */
    private static function presenceDe(Participant $p): array
    {
        return [
            'deconnecte' => $p->estDeconnecte(),
            'toursManques' => $p->tours_manques,
            'derniereActivite' => $p->est_ia ? null : $p->derniere_activite_at?->getTimestampMs(),
        ];
    }

    private static function forfait(MoteurDeJeu $moteur, int $equipeAdverse): array
    {
        $forfait = $moteur->forfaitPossible($equipeAdverse);

        return ['possible' => $forfait['possible'], 'possibleA' => $forfait['possibleA']?->getTimestampMs()];
    }
}
