<?php

namespace Tests\Feature;

use App\Events\RechercheLancee;
use App\Jeu\Classement;
use App\Jeu\MoteurDeJeu;
use App\Models\Partie;
use App\Models\Recherche;
use App\Models\Salon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Recherche automatique d'un adversaire, points, grades et page de classement. */
class ClassementTest extends TestCase
{
    use OutilsMultijoueur, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(\Database\Seeders\CatalogueSeeder::class);
    }

    private function joueur(string $pseudo, int $points = 0): User
    {
        $joueur = User::factory()->create(['pseudo' => $pseudo]);
        $joueur->forceFill(['points' => $points])->save();

        return $joueur->fresh();
    }

    /** $gagnant bat $perdant par abandon. */
    private function duel(User $gagnant, User $perdant): Partie
    {
        $partie = MoteurDeJeu::creerDuel($gagnant->fresh(), $perdant->fresh());
        (new MoteurDeJeu($partie))->abandonner($this->participantDe($partie, $perdant));

        return $partie->fresh();
    }

    public function test_deux_joueurs_qui_cherchent_tombent_dans_le_meme_duel(): void
    {
        [$a, $b] = [$this->joueur('Amiral'), $this->joueur('Vigie')];

        $this->actingAs($a)->postJson('/recherche')->assertOk()->assertJson(['url' => null]);
        $url = $this->actingAs($b)->postJson('/recherche')->assertOk()->assertJsonPath('adversaire.pseudo', 'Amiral')->json('url');
        // Le premier l'apprend à sa demande suivante, et aucune deuxième partie n'est créée
        $this->actingAs($a)->postJson('/recherche')->assertJson(['url' => $url])->assertJsonPath('adversaire.pseudo', 'Vigie');

        $this->assertSame(1, Partie::count());
        $this->assertSame(0, Recherche::count());
        $partie = Partie::first();
        $this->assertSame('joueur', $partie->mode);
        $this->assertNotNull($partie->fin_placement_at);
        $this->actingAs($a)->get('/recherche')->assertRedirect($url);
        $this->get("/parties/{$partie->id}/placement")->assertOk();
    }

    public function test_un_joueur_parti_n_est_plus_choisi(): void
    {
        [$a, $b, $c] = [$this->joueur('A1'), $this->joueur('B1'), $this->joueur('C1')];

        $this->actingAs($a)->postJson('/recherche');
        $this->postJson('/recherche/quitter')->assertOk();
        $this->actingAs($b)->postJson('/recherche')->assertJson(['url' => null]);
        $this->travel(Recherche::DELAI + 1)->seconds(); // l'onglet de B a planté : plus de nouvelles
        $this->actingAs($c)->postJson('/recherche')->assertJson(['url' => null]);
    }

    public function test_on_tombe_sur_le_joueur_le_plus_proche_au_classement(): void
    {
        $moi = $this->joueur('Moi', 300);
        foreach (['Loin' => 0, 'Proche' => 350, 'Haut' => 700] as $pseudo => $points) {
            Recherche::create(['user_id' => $this->joueur($pseudo, $points)->id, 'vue_at' => now()]);
        }

        $this->actingAs($moi)->postJson('/recherche')->assertJsonPath('adversaire.pseudo', 'Proche');
        $this->assertSame(2, Recherche::count());
    }

    public function test_trouver_un_adversaire_fait_quitter_son_salon(): void
    {
        [$a, $b] = [$this->joueur('A1'), $this->joueur('B1')];
        $salon = Salon::creerPar($a, 1);

        $this->actingAs($a)->postJson('/recherche');
        $this->assertTrue($salon->aPourMembre($a));
        $this->actingAs($b)->postJson('/recherche');
        $this->assertFalse($salon->aPourMembre($a));
        $this->assertSame('en_partie', $a->fresh()->statut_presence);
    }

    public function test_les_joueurs_presents_sont_prevenus_une_seule_fois(): void
    {
        Event::fake([RechercheLancee::class]);
        $moi = $this->joueur('Moi');
        $present = $this->joueur('Present');
        $present->forceFill(['derniere_activite_at' => now(), 'statut_presence' => 'en_ligne'])->save();
        $this->joueur('Absent')->forceFill(['derniere_activite_at' => now()->subHour(), 'statut_presence' => 'en_ligne'])->save();
        $this->joueur('EnDuel')->forceFill(['derniere_activite_at' => now(), 'statut_presence' => 'en_partie'])->save();

        $this->actingAs($moi)->postJson('/recherche')->assertJson(['enLigne' => 2]);
        $this->postJson('/recherche');

        Event::assertDispatchedTimes(RechercheLancee::class, 1);
        Event::assertDispatched(RechercheLancee::class, fn ($e) => array_map('strval', $e->broadcastOn()) === ["private-App.Models.User.{$present->id}"]);
    }

    public function test_les_points_d_un_duel(): void
    {
        [$a, $b] = [$this->joueur('A1', 100), $this->joueur('B1', 100)];
        $partie = $this->duel($a, $b);

        $this->assertSame([120, 90], [$a->fresh()->points, $b->fresh()->points]);
        $this->assertSame([20, -10], [$this->participantDe($partie, $a)->points, $this->participantDe($partie, $b)->points]);
        $this->actingAs($a)->get("/parties/{$partie->id}/fin")->assertOk()->assertSee('+20')->assertSee('Nouveau duel');
        $this->actingAs($b)->get("/parties/{$partie->id}/fin")->assertOk()->assertSee('-10');

        $this->assertGreaterThan(30, Classement::gain(0, 400)); // exploit
        $this->assertSame(5, Classement::gain(900, 0)); // victoire facile
    }

    public function test_les_points_ne_descendent_pas_sous_zero_et_une_promotion_est_annoncee(): void
    {
        [$a, $b] = [$this->joueur('A1', 25), $this->joueur('B1')];
        $partie = $this->duel($a, $b);

        $this->assertSame(0, $b->fresh()->points);
        $this->assertSame('Quartier-maître', $a->fresh()->grade()['nom']);
        $this->actingAs($a->fresh())->get("/parties/{$partie->id}/fin")->assertSee('Nouveau grade : Quartier-maître');

        // Revoir une ancienne victoire après être redescendu : pas de promotion annoncée, et pas d'erreur
        $a->fresh()->forceFill(['points' => 0])->save();
        $this->actingAs($a->fresh())->get("/parties/{$partie->id}/fin")->assertOk();
    }

    public function test_les_seuils_des_grades(): void
    {
        $this->assertSame('Matelot', Classement::grade(0)['nom']);
        $this->assertSame('Matelot', Classement::grade(39)['nom']);
        $this->assertSame(['nom' => 'Second maître', 'manque' => 60], Classement::grade(40)['suivant']);
        $this->assertNull(Classement::grade(9999)['suivant']);
        foreach (array_keys(Classement::GRADES) as $seuil) {
            $this->assertFileExists(public_path(Classement::grade($seuil)['image']));
        }
    }

    public function test_un_salon_public_compte_mais_ni_le_prive_ni_l_ia(): void
    {
        [$a, $b] = [$this->joueur('A1'), $this->joueur('B1')];

        $salon = $this->salonPret([1 => [$a], 2 => [$b]], 1);
        $salon->update(['est_prive' => true]);
        $amicale = $this->lancer($salon);
        (new MoteurDeJeu($amicale))->abandonner($this->participantDe($amicale, $b));
        $contreIa = MoteurDeJeu::creerPartieContreIA($a);
        (new MoteurDeJeu($contreIa))->abandonner($this->participantDe($contreIa, $a));
        $this->assertSame(0, $a->fresh()->points);
        $this->assertNull($a->placeAuClassement());

        $publique = $this->lancer($this->salonPret([1 => [$a], 2 => [$b]], 1));
        (new MoteurDeJeu($publique))->abandonner($this->participantDe($publique, $b));
        $this->assertSame(20, $a->fresh()->points);
    }

    public function test_la_page_classement(): void
    {
        [$a, $b, $c] = [$this->joueur('Corsaire'), $this->joueur('Vigie'), $this->joueur('Solitaire')];
        $this->actingAs($a)->get('/classement')->assertOk()->assertSee('La première place est libre');

        $this->duel($a, $b);
        $this->duel($a, $b);
        $c->forceFill(['niveau' => 7])->save();

        $page = $this->get('/classement')->assertOk()->assertSeeInOrder(['Corsaire', '2 victoires, 0 défaite', 'Vigie', '0 victoire, 2 défaites', 'Solitaire']);
        $this->assertSame(['Corsaire', 'Vigie'], $page->viewData('duels')->pluck('pseudo')->all());
        $this->assertSame('Solitaire', $page->viewData('niveaux')->first()->pseudo);
        $this->assertSame([1, 2, null], [$a->fresh()->placeAuClassement(), $b->fresh()->placeAuClassement(), $c->placeAuClassement()]);
        $page->assertDontSee('@example'); // jamais d'adresse email sur cette page
    }
}
