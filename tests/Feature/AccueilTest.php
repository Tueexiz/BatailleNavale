<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccueilTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_invite_arrive_sur_l_inscription_et_doit_se_connecter_pour_jouer(): void
    {
        $this->get('/')->assertOk()->assertSee('Créer un compte')->assertDontSee('noindex')
            ->assertSee('<h1 class="sr-only">Bataille Navale en ligne', false);
        $this->get('/accueil')->assertRedirect('/login');
        $this->get('/login')->assertSee('noindex');
    }

    public function test_un_invite_lit_les_regles_sans_compte(): void
    {
        $this->get('/regles')->assertOk()->assertSee('Se connecter')->assertSee('Coule les 5 navires')
            ->assertDontSee('noindex')->assertDontSee('Voir les armes à la boutique');
    }

    public function test_une_inscription_ratee_a_la_racine_y_revient_avec_ses_erreurs(): void
    {
        $this->from('/')->followingRedirects()->post('/register', ['pseudo' => 'ab', 'email' => 'x'])
            ->assertSee('Créer un compte')->assertSee('value="ab"', false);
    }

    public function test_un_joueur_connecte_va_droit_a_son_accueil(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertRedirect('/accueil');
    }

    public function test_les_moteurs_de_recherche_trouvent_le_plan_du_site(): void
    {
        config(['app.url' => 'https://exemple.fr']);

        $this->get('/robots.txt')->assertOk()->assertSee('Sitemap: https://exemple.fr/sitemap.xml');
        $this->get('/sitemap.xml')->assertOk()->assertSee('<loc>https://exemple.fr/</loc>', false)
            ->assertSee('<loc>https://exemple.fr/regles</loc>', false);
        $this->get('/')->assertSee('<link rel="canonical" href="https://exemple.fr/">', false);
    }

    public function test_l_accueil_affiche_niveau_et_monnaie(): void
    {
        $joueur = User::factory()->create(['pseudo' => 'Amiral', 'niveau' => 3, 'monnaie' => 1250]);

        $this->actingAs($joueur)->get('/accueil')
            ->assertOk()
            ->assertSee('Amiral')
            ->assertSee('1 250')
            ->assertSee("Contre l'IA", false);
    }

    public function test_l_accueil_propose_de_reprendre_la_partie_en_cours(): void
    {
        $this->seed(\Database\Seeders\CatalogueSeeder::class);
        $joueur = User::factory()->create()->fresh(); // fresh() : relit le niveau 1 mis par la base

        $this->actingAs($joueur)->get('/accueil')->assertOk()->assertDontSee('Reprendre ta partie');

        $this->post('/parties/ia');
        $partie = \App\Models\Partie::latest('id')->first();
        $this->get('/accueil')->assertSee('Reprendre ta partie')->assertSee(route('parties.show', $partie), false);

        $partie->update(['statut' => 'terminee']);
        $this->get('/accueil')->assertDontSee('Reprendre ta partie');
    }

    public function test_connexion_avec_le_pseudo(): void
    {
        $joueur = User::factory()->create(['pseudo' => 'Amiral']);

        $this->post('/login', ['identifiant' => 'Amiral', 'password' => 'password'])
            ->assertRedirect(route('accueil', absolute: false));
        $this->assertAuthenticatedAs($joueur);
    }

    public function test_contre_l_ia_mene_a_la_page_de_placement(): void
    {
        $this->seed(\Database\Seeders\CatalogueSeeder::class);
        $joueur = User::factory()->create();

        $redirection = $this->actingAs($joueur)->post('/parties/ia')->headers->get('Location');

        $this->get($redirection)
            ->assertOk()
            ->assertSee('x-data="placement(', false)
            ->assertSee('Porte-avions', false);
    }
}
