<?php

namespace App\Jeu;

use App\Models\Partie;
use App\Models\User;

/**
 * Points et grades des duels en ligne.
 * Battre un joueur mieux classé rapporte plus ; une défaite coûte la moitié de ce que gagne le vainqueur,
 * donc un joueur qui gagne une partie sur deux progresse quand même.
 */
class Classement
{
    /** Points nécessaires => grade, du plus bas au plus haut. Image : public/images/grades/{rang}.svg */
    public const GRADES = [
        0 => 'Matelot',
        40 => 'Quartier-maître',
        100 => 'Second maître',
        180 => 'Maître',
        280 => 'Enseigne',
        400 => 'Lieutenant',
        550 => 'Capitaine',
        750 => 'Amiral',
    ];

    /** Le grade pour ce nombre de points. suivant = null pour un Amiral. */
    public static function grade(int $points): array
    {
        $points = max(0, $points);
        $seuils = array_keys(self::GRADES);
        $rang = count(array_filter($seuils, fn (int $seuil) => $seuil <= $points));
        $seuil = $seuils[$rang - 1];
        $suivant = $seuils[$rang] ?? null;

        return [
            'rang' => $rang,
            'nom' => self::GRADES[$seuil],
            'image' => "/images/grades/$rang.svg",
            'suivant' => $suivant === null ? null : ['nom' => self::GRADES[$suivant], 'manque' => $suivant - $points],
            'pourcentage' => $suivant === null ? 100 : (int) floor(($points - $seuil) / ($suivant - $seuil) * 100),
        ];
    }

    /** Formule Elo : 20 points entre joueurs égaux, jusqu'à 40 contre un joueur bien mieux classé, jamais moins de 5. */
    public static function gain(int $pointsGagnant, int $pointsPerdant): int
    {
        $chances = 1 / (1 + 10 ** (($pointsPerdant - $pointsGagnant) / 400));

        return max(5, (int) round(40 * (1 - $chances)));
    }

    /** Distribue les points d'un duel terminé. Les points d'un joueur ne descendent jamais sous 0. */
    public static function compter(Partie $partie, int $equipeGagnante): void
    {
        $joueurs = $partie->participants()->whereNotNull('user_id')->with('user')->get();
        if (! $partie->estClassee() || $joueurs->count() !== 2) {
            return; // l'adversaire a pu supprimer son compte
        }

        $gagnant = $joueurs->firstWhere('equipe', $equipeGagnante);
        $perdant = $joueurs->firstWhere('equipe', '!=', $equipeGagnante);
        $gain = self::gain($gagnant->user->points, $perdant->user->points);

        foreach ([[$gagnant, $gain], [$perdant, -min($perdant->user->points, intdiv($gain, 2))]] as [$participant, $points]) {
            $participant->update(['points' => $points]);
            User::whereKey($participant->user_id)->increment('points', $points);
        }
    }
}
