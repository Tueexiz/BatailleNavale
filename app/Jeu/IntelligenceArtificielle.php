<?php

namespace App\Jeu;

use App\Models\Participant;
use App\Models\Tir;

/**
 * L'IA utilise la stratégie classique "CHASSE / CIBLE" :
 *
 *  - CIBLE : si elle a touché un navire pas encore coulé, elle tire autour.
 *            Si elle a déjà 2 touches alignées, elle continue dans cet axe.
 *  - CHASSE : sinon, elle tire au hasard, mais seulement sur une case sur deux
 *            (comme un damier). Le plus petit navire fait 2 cases, il ne peut
 *            donc pas se cacher entre deux cases du damier.
 *
 * Si l'IA est "aveuglée" (brouillage radar / pression), elle tire au hasard.
 */
class IntelligenceArtificielle
{
    private const DIRECTIONS = [[1, 0], [-1, 0], [0, 1], [0, -1]];

    public static function choisirCase(Participant $ia, MoteurDeJeu $moteur): array
    {
        $taille = $moteur->partie()->taille_grille;
        $visees = $moteur->casesVisees($ia->equipe);
        $libre = fn (int $x, int $y) => Placement::dansLaGrille($x, $y, $taille) && ! isset($visees["$x,$y"]);

        // Aveuglée par un bonus du joueur : tir au hasard
        if ($ia->effet('ia_aveugle') > 0) {
            $ia->definirEffet('ia_aveugle', $ia->effet('ia_aveugle') - 1);
            $ia->save();

            return self::auHasard($moteur->casesLibres($ia->equipe));
        }

        // Les "blessures" : cases touchées d'un navire pas encore coulé
        $blessures = Tir::where('participant_id', $ia->id)
            ->whereHas('navireTouche', fn ($q) => $q->where('est_coule', false))
            ->get(['x', 'y'])->map(fn ($t) => [$t->x, $t->y])->all();
        $estBlesse = fn (int $x, int $y) => in_array([$x, $y], $blessures);

        // --- Mode CIBLE ---
        if ($blessures) {
            $alignees = [];
            $voisines = [];

            foreach ($blessures as [$x, $y]) {
                foreach (self::DIRECTIONS as [$dx, $dy]) {
                    if ($estBlesse($x + $dx, $y + $dy)) {
                        // Deux touches alignées : on prolonge la ligne dans les deux sens
                        $cx = $x;
                        $cy = $y;
                        while ($estBlesse($cx, $cy)) {
                            $cx += $dx;
                            $cy += $dy;
                        }
                        if ($libre($cx, $cy)) {
                            $alignees[] = [$cx, $cy];
                        }
                    } elseif ($libre($x + $dx, $y + $dy)) {
                        $voisines[] = [$x + $dx, $y + $dy];
                    }
                }
            }

            if ($alignees) {
                return self::auHasard($alignees);
            }
            if ($voisines) {
                return self::auHasard($voisines);
            }
        }

        // --- Mode CHASSE : damier ---
        $libres = $moteur->casesLibres($ia->equipe);
        $damier = array_values(array_filter($libres, fn ($c) => ($c[0] + $c[1]) % 2 === 0));

        return self::auHasard($damier ?: $libres);
    }

    private static function auHasard(array $cases): array
    {
        return $cases[array_rand($cases)];
    }
}
