<?php

namespace App\Jeu;

use App\Models\TypeBateau;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Règles de placement côté SERVEUR.
 * Ce sont les mêmes que resources/js/jeu/reglesPlacement.js, mais ici on
 * ne fait pas confiance au navigateur : tout est revérifié.
 */
class Placement
{
    public const NB_CAISSES = 3;

    /** Cases [x, y] occupées par un bateau. */
    public static function cases(int $x, int $y, int $taille, string $orientation): array
    {
        $cases = [];
        for ($i = 0; $i < $taille; $i++) {
            $cases[] = $orientation === 'H' ? [$x + $i, $y] : [$x, $y + $i];
        }

        return $cases;
    }

    /**
     * Vérifie une flotte complète envoyée par le joueur.
     *
     * @param  array  $navires  [['type_bateau_id' => 1, 'x' => 0, 'y' => 0, 'orientation' => 'H'], ...]
     * @param  array  $caisses  [['x' => 3, 'y' => 4], ...]
     *
     * @throws ValidationException
     */
    public static function verifier(array $navires, array $caisses, int $tailleGrille, Collection $types): void
    {
        // 1. Exactement un bateau de chaque type
        $idsEnvoyes = collect($navires)->pluck('type_bateau_id')->map(fn ($id) => (int) $id)->sort()->values();
        if ($idsEnvoyes->all() !== $types->pluck('id')->sort()->values()->all()) {
            self::erreur('navires', 'Il faut placer exactement un navire de chaque type.');
        }

        // 2. Pas de dépassement, pas de superposition
        $occupees = [];
        foreach ($navires as $navire) {
            $type = $types->firstWhere('id', (int) $navire['type_bateau_id']);
            foreach (self::cases($navire['x'], $navire['y'], $type->taille, $navire['orientation']) as [$x, $y]) {
                if (! self::dansLaGrille($x, $y, $tailleGrille)) {
                    self::erreur('navires', "Le {$type->nom} dépasse de la grille.");
                }
                if (isset($occupees["$x,$y"])) {
                    self::erreur('navires', "Le {$type->nom} chevauche un autre navire.");
                }
                $occupees["$x,$y"] = true;
            }
        }

        // 3. Les caisses : le bon nombre, dans la grille, pas deux sur la même case
        if (count($caisses) !== self::NB_CAISSES) {
            self::erreur('caisses', 'Il faut placer '.self::NB_CAISSES.' caisses.');
        }
        $positions = [];
        foreach ($caisses as $caisse) {
            if (! self::dansLaGrille($caisse['x'], $caisse['y'], $tailleGrille) || isset($positions["{$caisse['x']},{$caisse['y']}"])) {
                self::erreur('caisses', 'Position de caisse invalide.');
            }
            $positions["{$caisse['x']},{$caisse['y']}"] = true;
        }
    }

    /** Place une flotte au hasard (utilisé par l'IA). */
    public static function flotteAleatoire(Collection $types, int $tailleGrille): array
    {
        $occupees = [];
        $navires = [];

        foreach ($types as $type) {
            do {
                $orientation = random_int(0, 1) ? 'H' : 'V';
                $x = random_int(0, $tailleGrille - 1);
                $y = random_int(0, $tailleGrille - 1);
                $cases = self::cases($x, $y, $type->taille, $orientation);
                $ok = collect($cases)->every(fn ($c) => self::dansLaGrille($c[0], $c[1], $tailleGrille) && ! isset($occupees["{$c[0]},{$c[1]}"]));
            } while (! $ok);

            foreach ($cases as [$cx, $cy]) {
                $occupees["$cx,$cy"] = true;
            }
            $navires[] = ['type_bateau_id' => $type->id, 'x' => $x, 'y' => $y, 'orientation' => $orientation];
        }

        return $navires;
    }

    /** Positions de caisses au hasard, toutes différentes. */
    public static function caissesAleatoires(int $tailleGrille): array
    {
        $caisses = [];
        while (count($caisses) < self::NB_CAISSES) {
            $x = random_int(0, $tailleGrille - 1);
            $y = random_int(0, $tailleGrille - 1);
            $caisses["$x,$y"] = ['x' => $x, 'y' => $y];
        }

        return array_values($caisses);
    }

    public static function dansLaGrille(int $x, int $y, int $taille): bool
    {
        return $x >= 0 && $y >= 0 && $x < $taille && $y < $taille;
    }

    private static function erreur(string $champ, string $message): never
    {
        throw ValidationException::withMessages([$champ => $message]);
    }
}
