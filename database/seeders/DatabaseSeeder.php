<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogueSeeder::class);

        // Comptes de test (mot de passe : "password")
        User::factory()->create(['pseudo' => 'Amiral', 'email' => 'amiral@test.fr', 'niveau' => 5, 'monnaie' => 3000]);
        User::factory()->create(['pseudo' => 'Moussaillon', 'email' => 'moussaillon@test.fr']);
    }
}
