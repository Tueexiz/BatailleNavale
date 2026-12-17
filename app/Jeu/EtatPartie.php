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
            ->where('equipe_cible', $equipeCible)->orderBy('id')->get(['x', 'y', 'resultat'])->toArray();

        $prochaineArme = $moteur->armePrete($moi);
        $actif = $partie->statut === 'en_cours' ? $moteur->participantActif() : null;
        $participants = $partie->participants()->with('user')->orderBy('ordre_tour')->get();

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
            ],
            // Tous les participants dans l'ordre des tours (infos publiques uniquement)
            'participants' => $participants->map(fn ($p) => [
                'id' => $p->id,
                'nom' => MoteurDeJeu::nomDe($p),
                'equipe' => $p->equipe,
                'estIa' => $p->est_ia,
                'placementValide' => $p->placement_valide,
                'flotteCoulee' => $p->placement_valide && $p->navires()->where('est_coule', false)->doesntExist(),
            ])->all(),
            'moi' => [
                'id' => $moi->id,
                'nom' => MoteurDeJeu::nomDe($moi),
                'equipe' => $moi->equipe,
                'serie' => $moi->serie_en_cours,
                'meilleureSerie' => $moi->meilleure_serie,
                'tirs' => $moi->nb_tirs,
                'touches' => $moi->nb_touches,
                'monnaie' => $moi->monnaie_gagnee,
                'xp' => $moi->xp_gagne,
                'tirsBonus' => $moi->effet('tirs_bonus'),
            ],
            // Ma flotte : je vois tout
            'flotte' => $moi->navires()->with('typeBateau', 'exemplaireArme.arme')->orderBy('id')->get()
                ->map(fn ($n) => MoteurDeJeu::decrireNavire($n) + [
                    'coule' => $n->est_coule,
                    'arme' => $n->exemplaireArme ? [
                        'nom' => $n->exemplaireArme->arme->nom,
                        'recharge' => $n->exemplaireArme->arme->recharge_tirs,
                        'compteur' => $n->compteur_recharge,
                    ] : null,
                ])->all(),
            // En équipe : les navires de mes coéquipiers (même grille commune, même camp : je peux les voir)
            'flotteAlliee' => Navire::with('typeBateau')
                ->whereHas('participant', fn ($q) => $q->where('partie_id', $partie->id)->where('equipe', $moi->equipe)->where('id', '!=', $moi->id))
                ->orderBy('id')->get()
                ->map(fn ($n) => MoteurDeJeu::decrireNavire($n) + ['coule' => $n->est_coule])->all(),
            'grilleAlliee' => [
                'tirs' => $tirsSur($moi->equipe),
            ],
            'grilleEnnemie' => [
                'tirs' => $tirsSur($adverse),
                // Seuls les navires ennemis COULÉS sont révélés
                'naviresCoules' => $moteur->navires($adverse)->where('est_coule', true)
                    ->map(fn ($n) => MoteurDeJeu::decrireNavire($n))->values()->all(),
                // Les caisses de mon équipe (en équipe, n'importe quel coéquipier peut les ramasser)
                'caisses' => Caisse::whereHas('poseur', fn ($q) => $q->where('partie_id', $partie->id)->where('equipe', $moi->equipe))->get()
                    ->map(fn ($c) => ['x' => $c->x, 'y' => $c->y, 'recuperee' => $c->recupere_par_id !== null])->all(),
                'revelees' => array_values($moi->effet('revelees', [])),
            ],
            'prochaineArme' => $prochaineArme?->exemplaireArme->arme->nom,
            'series' => Serie::orderBy('tirs_requis')->get(['nom', 'tirs_requis', 'description'])->toArray(),
        ];
    }
}
