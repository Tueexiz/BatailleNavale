<?php

namespace App\Jeu;

/**
 * Traduit l'effet d'une arme en liste de cases.
 * Chaque méthode renvoie :
 *   - 'tirs'    : cases sur lesquelles on tire
 *   - 'revele'  : cases dont on révèle le contenu (sans tirer)
 *   - 'bonus'   : nombre de tirs supplémentaires gagnés
 * La torpille est gérée par le moteur, car elle a besoin de connaître la grille.
 */
class ArmesSpeciales
{
    public static function cases(string $effet, int $x, int $y, int $taille): array
    {
        $resultat = match ($effet) {
            // La case visée + ses 4 voisines
            'croix' => ['tirs' => [[$x, $y], [$x - 1, $y], [$x + 1, $y], [$x, $y - 1], [$x, $y + 1]]],
            // Un carré 2×2 dont la case visée est le coin haut-gauche
            'carre_2x2' => ['tirs' => [[$x, $y], [$x + 1, $y], [$x, $y + 1], [$x + 1, $y + 1]]],
            // Trois cases alignées horizontalement, centrées sur la case visée
            'ligne_3' => ['tirs' => [[$x - 1, $y], [$x, $y], [$x + 1, $y]]],
            // Un tir normal + un tir bonus
            'double' => ['tirs' => [[$x, $y]], 'bonus' => 1],
            // Tir normal + on révèle la zone 3×3 autour
            'sonar_3x3' => ['tirs' => [[$x, $y]], 'revele' => self::zone($x, $y, 1)],
            // Tir normal + on révèle toute la colonne
            'revele_colonne' => ['tirs' => [[$x, $y]], 'revele' => array_map(fn ($ligne) => [$x, $ligne], range(0, $taille - 1))],
            default => ['tirs' => [[$x, $y]]],
        };

        // On enlève les cases hors de la grille
        $dansGrille = fn ($c) => Placement::dansLaGrille($c[0], $c[1], $taille);

        return [
            'tirs' => array_values(array_filter($resultat['tirs'], $dansGrille)),
            'revele' => array_values(array_filter($resultat['revele'] ?? [], $dansGrille)),
            'bonus' => $resultat['bonus'] ?? 0,
        ];
    }

    /** Toutes les cases à une distance <= $rayon de (x, y). */
    public static function zone(int $x, int $y, int $rayon): array
    {
        $cases = [];
        for ($dy = -$rayon; $dy <= $rayon; $dy++) {
            for ($dx = -$rayon; $dx <= $rayon; $dx++) {
                $cases[] = [$x + $dx, $y + $dy];
            }
        }

        return $cases;
    }
}
