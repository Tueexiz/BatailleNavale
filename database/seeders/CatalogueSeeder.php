<?php

namespace Database\Seeders;

use App\Models\Arme;
use App\Models\Serie;
use App\Models\TypeBateau;
use Illuminate\Database\Seeder;

/**
 * Remplit les tables "catalogue" : bateaux, armes de la boutique, séries de tirs.
 * Les valeurs (prix, niveaux, recharges) sont un premier équilibrage, à ajuster en jouant.
 */
class CatalogueSeeder extends Seeder
{
    public function run(): void
    {
        $types = [];
        foreach ([
            ['Porte-avions', 5],
            ['Cuirassé', 4],
            ['Croiseur', 3],
            ['Sous-marin', 3],
            ['Torpilleur', 2],
        ] as [$nom, $taille]) {
            $types[$nom] = TypeBateau::create(['nom' => $nom, 'taille' => $taille]);
        }

        $this->call(BateauSeeder::class);

        // [nom, description, niveau requis, prix, recharge (tirs), effet, bateau compatible (null = universelle)]
        $armes = [
            ['Salve en croix', 'Touche la case visée et les 4 cases voisines.', 1, 300, 5, 'croix', null],
            ['Tir double', 'Tire deux fois de suite.', 2, 400, 5, 'double', 'Croiseur'],
            ['Sonar', 'Révèle si une zone 3×3 contient un navire.', 3, 500, 6, 'sonar_3x3', null],
            ['Bordée', 'Touche un carré de 2×2 cases.', 4, 700, 6, 'carre_2x2', 'Cuirassé'],
            ['Raid aérien', 'Trois frappes alignées sur une ligne.', 5, 900, 7, 'ligne_3', 'Porte-avions'],
            ['Torpille', 'Avance sur une ligne et explose sur le premier navire rencontré.', 6, 1000, 8, 'torpille', 'Sous-marin'],
            ['Fusée éclairante', 'Révèle pendant un tour toute une colonne.', 8, 1200, 8, 'revele_colonne', 'Torpilleur'],
        ];
        foreach ($armes as [$nom, $description, $niveau, $prix, $recharge, $effet, $bateau]) {
            Arme::create([
                'nom' => $nom,
                'description' => $description,
                'niveau_requis' => $niveau,
                'prix' => $prix,
                'recharge_tirs' => $recharge,
                'effet' => $effet,
                'type_bateau_id' => $bateau ? $types[$bateau]->id : null,
            ]);
        }

        // [nom, description, touches consécutives, effet, cible]
        $series = [
            ['Éclaireurs', 'Révèle temporairement une zone 3×3 de la grille ennemie.', 3, 'revele_3x3', 'soi'],
            ['Brouillage radar', "L'adversaire ne voit pas le résultat de ses 2 prochains tirs.", 5, 'brouillage', 'adversaire'],
            ['Barrage', 'Trois tirs gratuits ce tour-ci.', 7, 'tir_triple', 'soi'],
            ['Pression', "Le temps de réflexion de l'adversaire passe à 10 s pendant 3 tours.", 9, 'chrono_reduit', 'adversaire'],
        ];
        foreach ($series as [$nom, $description, $tirs, $effet, $cible]) {
            Serie::create(compact('nom', 'description', 'effet', 'cible') + ['tirs_requis' => $tirs]);
        }
    }
}
