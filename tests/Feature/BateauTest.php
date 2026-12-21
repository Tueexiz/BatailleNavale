<?php

namespace Tests\Feature;

use App\Jeu\EtatPartie;
use App\Jeu\MoteurDeJeu;
use App\Jeu\Placement;
use App\Models\Arme;
use App\Models\Bateau;
use App\Models\ExemplaireArme;
use App\Models\Navire;
use App\Models\Participant;
use App\Models\TypeBateau;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Les bateaux de la boutique : achat, bonus en bataille, pièces gagnées à chaque niveau. */
class BateauTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogueSeeder::class);
    }

    private function bateau(string $type): Bateau
    {
        return Bateau::whereRelation('typeBateau', 'nom', $type)->firstOrFail();
    }

    /** Place la flotte du joueur et renvoie son navire de ce type, équipé d'une Salve en croix (5 tirs). */
    private function navireArme(User $joueur, string $type): Navire
    {
        ExemplaireArme::create([
            'user_id' => $joueur->id,
            'arme_id' => Arme::where('nom', 'Salve en croix')->value('id'),
            'type_bateau_equipe_id' => TypeBateau::where('nom', $type)->value('id'),
        ]);
        $partie = MoteurDeJeu::creerPartieContreIA($joueur);
        (new MoteurDeJeu($partie))->validerPlacement(
            $partie->participants()->where('user_id', $joueur->id)->first(),
            Placement::flotteAleatoire(TypeBateau::orderBy('id')->get(), 10),
            Placement::caissesAleatoires(10),
        );

        return Navire::whereRelation('participant', 'user_id', $joueur->id)->whereRelation('typeBateau', 'nom', $type)->firstOrFail();
    }

    public function test_la_boutique_affiche_les_bateaux(): void
    {
        $joueur = User::factory()->create(['niveau' => 5, 'monnaie' => 800]);

        $this->actingAs($joueur)->get(route('boutique'))->assertOk()
            ->assertSee($this->bateau('Torpilleur')->nom)
            ->assertSee('Niveau 15 requis');
    }

    public function test_acheter_un_bateau_debite_les_pieces(): void
    {
        $joueur = User::factory()->create(['niveau' => 5, 'monnaie' => 1000]);

        $this->actingAs($joueur)->post(route('boutique.bateau', $this->bateau('Torpilleur')))->assertSessionHas('succes');

        $this->assertSame(200, $joueur->fresh()->monnaie);
        $this->assertTrue($joueur->bateaux()->whereKey($this->bateau('Torpilleur')->id)->exists());
    }

    public function test_achat_refuse_sans_le_niveau_sans_les_pieces_ou_deja_achete(): void
    {
        $debutant = User::factory()->create(['niveau' => 4, 'monnaie' => 5000]);
        $this->actingAs($debutant)->post(route('boutique.bateau', $this->bateau('Croiseur')))->assertSessionHas('erreur');
        $this->assertSame(5000, $debutant->fresh()->monnaie);

        $pauvre = User::factory()->create(['niveau' => 5, 'monnaie' => 799]);
        $this->actingAs($pauvre)->post(route('boutique.bateau', $this->bateau('Croiseur')))->assertSessionHas('erreur');
        $this->assertSame(799, $pauvre->fresh()->monnaie);

        $riche = User::factory()->create(['niveau' => 5, 'monnaie' => 5000]);
        $this->actingAs($riche)->post(route('boutique.bateau', $this->bateau('Croiseur')))->assertSessionHas('succes');
        $this->actingAs($riche)->post(route('boutique.bateau', $this->bateau('Croiseur')))->assertSessionHas('erreur');
        $this->assertSame(4200, $riche->fresh()->monnaie);
        $this->assertSame(1, $riche->bateaux()->count());
    }

    public function test_un_bateau_achete_accelere_la_recharge(): void
    {
        $sans = $this->navireArme(User::factory()->create(), 'Torpilleur');
        $this->assertSame([5, 0], [$sans->rechargeTirs(), $sans->compteur_recharge]);

        // [type, recharge de la Salve en croix (5 tirs), charge au départ]
        foreach ([['Torpilleur', 4, 0], ['Croiseur', 4, 0], ['Sous-marin', 3, 0], ['Cuirassé', 3, 2], ['Porte-avions', 3, 3]] as [$type, $recharge, $depart]) {
            $joueur = User::factory()->create();
            $joueur->bateaux()->attach($this->bateau($type));
            $navire = $this->navireArme($joueur, $type);

            $this->assertSame([$recharge, $depart], [$navire->rechargeTirs(), $navire->compteur_recharge], $type);
        }
    }

    public function test_le_porte_avions_tire_son_arme_des_le_premier_tour(): void
    {
        $joueur = User::factory()->create();
        $joueur->bateaux()->attach($this->bateau('Porte-avions'));
        $participant = $this->navireArme($joueur, 'Porte-avions')->participant;
        $partie = $participant->partie;

        $arme = EtatPartie::pour($participant->fresh())['flotte'][0]['arme'];
        $this->assertSame([3, 3], [$arme['recharge'], $arme['compteur']]);

        $evenements = (new MoteurDeJeu($partie->fresh()))->jouerTour($participant->fresh(), 5, 5);
        $this->assertSame('arme', $evenements[0]['type']);
    }

    public function test_acheter_pendant_une_partie_ne_change_pas_la_partie_en_cours(): void
    {
        $joueur = User::factory()->create();
        $navire = $this->navireArme($joueur, 'Croiseur');
        $joueur->bateaux()->attach($this->bateau('Croiseur'));

        $this->assertSame(5, $navire->fresh()->rechargeTirs());
    }

    public function test_chaque_niveau_passe_rapporte_des_pieces(): void
    {
        $joueur = User::factory()->create(['niveau' => 1, 'xp' => 0, 'monnaie' => 10]);

        $joueur->gagnerXp(450); // niveaux 2 et 3 : 50 × 2 + 50 × 3

        $this->assertSame(260, $joueur->fresh()->monnaie);
    }

    public function test_la_prime_de_niveau_est_comptee_dans_le_butin(): void
    {
        $joueur = User::factory()->create(['niveau' => 1, 'xp' => 60, 'monnaie' => 0]); // + 50 XP de défaite = niveau 2
        $participant = $this->navireArme($joueur, 'Croiseur')->participant;

        (new MoteurDeJeu($participant->partie->fresh()))->abandonner($participant);

        $joueur->refresh();
        $participant = Participant::find($participant->id);
        $this->assertSame([2, 140], [$joueur->niveau, $joueur->monnaie]); // 40 (défaite) + 100 (niveau 2)
        $this->assertSame([140, 100], [$participant->monnaie_gagnee, $participant->effet('prime_niveaux')]);
    }
}
