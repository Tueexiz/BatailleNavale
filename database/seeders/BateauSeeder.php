<?php

namespace Database\Seeders;

use App\Models\Bateau;
use App\Models\TypeBateau;
use Illuminate\Database\Seeder;

/** Les bateaux de la boutique. Prix et bonus : à ajuster ici, puis relancer ce seeder. */
class BateauSeeder extends Seeder
{
    public function run(): void
    {
        // [type remplacé, nom, niveau requis, prix, tirs de recharge en moins, charge au départ (%)]
        foreach ([
            ['Torpilleur', 'Mistral', 5, 800, 1, 0],
            ['Croiseur', 'Tempête', 5, 800, 1, 0],
            ['Sous-marin', 'Abysse', 8, 1500, 2, 0],
            ['Cuirassé', 'Colosse', 11, 2500, 2, 50],
            ['Porte-avions', 'Titan', 15, 4000, 2, 100],
        ] as [$type, $nom, $niveau, $prix, $bonus, $charge]) {
            Bateau::updateOrCreate(
                ['type_bateau_id' => TypeBateau::where('nom', $type)->value('id')],
                ['nom' => $nom, 'niveau_requis' => $niveau, 'prix' => $prix, 'bonus_recharge' => $bonus, 'charge_depart' => $charge],
            );
        }
    }
}
