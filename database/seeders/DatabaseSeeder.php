<?php

namespace Database\Seeders;

use App\Models\Arme;
use App\Models\ExemplaireArme;
use App\Models\TypeBateau;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogueSeeder::class);

        // Comptes de test (mot de passe : "password")
        $amiral = User::factory()->create(['pseudo' => 'Amiral', 'email' => 'amiral@test.fr', 'niveau' => 5, 'monnaie' => 3000]);
        User::factory()->create(['pseudo' => 'Moussaillon', 'email' => 'moussaillon@test.fr']);

        // L'Amiral a déjà 3 armes équipées, pour tester les armes spéciales en partie
        foreach (['Salve en croix' => 'Porte-avions', 'Sonar' => 'Torpilleur', 'Bordée' => 'Cuirassé'] as $arme => $bateau) {
            ExemplaireArme::create([
                'user_id' => $amiral->id,
                'arme_id' => Arme::where('nom', $arme)->value('id'),
                'type_bateau_equipe_id' => TypeBateau::where('nom', $bateau)->value('id'),
            ]);
        }
    }
}
