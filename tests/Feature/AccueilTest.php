<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccueilTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_invite_est_redirige_vers_la_connexion(): void
    {
        $this->get('/')->assertRedirect('/accueil');
        $this->get('/accueil')->assertRedirect('/login');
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
