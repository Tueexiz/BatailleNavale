<?php

namespace Tests\Feature;

use App\Models\Arme;
use App\Models\ExemplaireArme;
use App\Models\TypeBateau;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventaireTest extends TestCase
{
    use RefreshDatabase;

    private User $joueur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogueSeeder::class);
        $this->joueur = User::factory()->create();
    }

    private function exemplaire(string $arme, ?User $proprietaire = null): ExemplaireArme
    {
        return ExemplaireArme::create([
            'user_id' => ($proprietaire ?? $this->joueur)->id,
            'arme_id' => Arme::where('nom', $arme)->value('id'),
        ]);
    }

    private function type(string $nom): TypeBateau
    {
        return TypeBateau::where('nom', $nom)->first();
    }

    public function test_equiper_une_arme_universelle_sur_un_bateau(): void
    {
        $exemplaire = $this->exemplaire('Sonar'); // universelle

        $this->actingAs($this->joueur)
            ->post(route('inventaire.equiper', $exemplaire), ['type_bateau_id' => $this->type('Croiseur')->id])
            ->assertSessionHas('succes');

        $this->assertSame($this->type('Croiseur')->id, $exemplaire->fresh()->type_bateau_equipe_id);
    }

    public function test_arme_specifique_refusee_sur_le_mauvais_bateau(): void
    {
        $exemplaire = $this->exemplaire('Bordée'); // réservée au Cuirassé

        $this->actingAs($this->joueur)
            ->post(route('inventaire.equiper', $exemplaire), ['type_bateau_id' => $this->type('Torpilleur')->id])
            ->assertSessionHas('erreur');

        $this->assertNull($exemplaire->fresh()->type_bateau_equipe_id);

        // Et sur le bon bateau, ça marche
        $this->actingAs($this->joueur)
            ->post(route('inventaire.equiper', $exemplaire), ['type_bateau_id' => $this->type('Cuirassé')->id])
            ->assertSessionHas('succes');
        $this->assertSame($this->type('Cuirassé')->id, $exemplaire->fresh()->type_bateau_equipe_id);
    }

    public function test_equiper_sur_un_emplacement_occupe_remplace_l_ancien(): void
    {
        $ancien = $this->exemplaire('Sonar');
        $nouveau = $this->exemplaire('Salve en croix');
        $croiseur = $this->type('Croiseur');

        $this->actingAs($this->joueur)->post(route('inventaire.equiper', $ancien), ['type_bateau_id' => $croiseur->id]);
        $this->actingAs($this->joueur)->post(route('inventaire.equiper', $nouveau), ['type_bateau_id' => $croiseur->id]);

        $this->assertNull($ancien->fresh()->type_bateau_equipe_id);
        $this->assertSame($croiseur->id, $nouveau->fresh()->type_bateau_equipe_id);
    }

    public function test_desequiper_range_l_arme(): void
    {
        $exemplaire = $this->exemplaire('Sonar');
        $exemplaire->update(['type_bateau_equipe_id' => $this->type('Croiseur')->id]);

        $this->actingAs($this->joueur)->post(route('inventaire.desequiper', $exemplaire))->assertSessionHas('succes');

        $this->assertNull($exemplaire->fresh()->type_bateau_equipe_id);
    }

    public function test_impossible_d_equiper_l_exemplaire_d_un_autre_joueur(): void
    {
        $autre = User::factory()->create();
        $exemplaire = $this->exemplaire('Sonar', $autre);

        $this->actingAs($this->joueur)
            ->post(route('inventaire.equiper', $exemplaire), ['type_bateau_id' => $this->type('Croiseur')->id])
            ->assertForbidden();
        $this->actingAs($this->joueur)->post(route('inventaire.desequiper', $exemplaire))->assertForbidden();

        $this->assertNull($exemplaire->fresh()->type_bateau_equipe_id);
    }
}
