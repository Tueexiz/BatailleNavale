<?php

namespace Tests\Feature;

use App\Models\Arme;
use App\Models\ExemplaireArme;
use App\Models\TypeBateau;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BoutiqueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogueSeeder::class);
    }

    public function test_la_boutique_affiche_le_catalogue(): void
    {
        $joueur = User::factory()->create(['niveau' => 1]);

        $this->actingAs($joueur)->get(route('boutique'))
            ->assertOk()
            ->assertSee('Salve en croix')
            ->assertSee('Niveau 8 requis'); // la Fusée éclairante est verrouillée
    }

    public function test_achat_reussi_debite_et_cree_un_exemplaire(): void
    {
        $joueur = User::factory()->create(['niveau' => 1, 'monnaie' => 1000]);
        $arme = Arme::where('nom', 'Salve en croix')->first(); // niveau 1, 300 pièces

        $this->actingAs($joueur)->post(route('boutique.acheter', $arme))->assertSessionHas('succes');

        $this->assertSame(700, $joueur->fresh()->monnaie);
        $this->assertDatabaseHas('exemplaires_armes', [
            'user_id' => $joueur->id, 'arme_id' => $arme->id, 'type_bateau_equipe_id' => null,
        ]);
    }

    public function test_on_peut_acheter_plusieurs_exemplaires(): void
    {
        $joueur = User::factory()->create(['niveau' => 1, 'monnaie' => 1000]);
        $arme = Arme::where('nom', 'Salve en croix')->first();

        $this->actingAs($joueur)->post(route('boutique.acheter', $arme));
        $this->actingAs($joueur)->post(route('boutique.acheter', $arme));

        $this->assertSame(2, ExemplaireArme::where('user_id', $joueur->id)->count());
        $this->assertSame(400, $joueur->fresh()->monnaie);
    }

    public function test_achat_refuse_si_niveau_insuffisant(): void
    {
        $joueur = User::factory()->create(['niveau' => 1, 'monnaie' => 5000]);
        $arme = Arme::where('nom', 'Raid aérien')->first(); // niveau 5

        $this->actingAs($joueur)->post(route('boutique.acheter', $arme))->assertSessionHas('erreur');

        $this->assertSame(5000, $joueur->fresh()->monnaie);
        $this->assertSame(0, ExemplaireArme::count());
    }

    public function test_achat_refuse_si_monnaie_insuffisante(): void
    {
        $joueur = User::factory()->create(['niveau' => 10, 'monnaie' => 100]);
        $arme = Arme::where('nom', 'Sonar')->first(); // 500 pièces

        $this->actingAs($joueur)->post(route('boutique.acheter', $arme))->assertSessionHas('erreur');

        $this->assertSame(100, $joueur->fresh()->monnaie);
        $this->assertSame(0, ExemplaireArme::count());
    }
}
