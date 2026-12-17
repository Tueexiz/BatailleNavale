<?php

namespace App\Jeu;

use App\Models\Caisse;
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

        return [
            'partie' => [
                'id' => $partie->id,
                'statut' => $partie->statut,
                'taille' => $partie->taille_grille,
                'tour' => $partie->numero_tour,
                'monTour' => $partie->statut === 'en_cours' && $moteur->participantActif()->id === $moi->id,
            ],
            'moi' => [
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
            'grilleAlliee' => [
                'tirs' => $tirsSur($moi->equipe),
            ],
            'grilleEnnemie' => [
                'tirs' => $tirsSur($adverse),
                // Seuls les navires ennemis COULÉS sont révélés
                'naviresCoules' => $moteur->navires($adverse)->where('est_coule', true)
                    ->map(fn ($n) => MoteurDeJeu::decrireNavire($n))->values()->all(),
                // Mes caisses (je sais où je les ai posées)
                'caisses' => Caisse::where('participant_id', $moi->id)->get()
                    ->map(fn ($c) => ['x' => $c->x, 'y' => $c->y, 'recuperee' => $c->recupere_par_id !== null])->all(),
                'revelees' => array_values($moi->effet('revelees', [])),
            ],
            'prochaineArme' => $prochaineArme?->exemplaireArme->arme->nom,
            'series' => Serie::orderBy('tirs_requis')->get(['nom', 'tirs_requis', 'description'])->toArray(),
        ];
    }
}
