<?php

namespace Tests\Feature;

use App\Events\PartieDemarree;
use App\Events\PartieTerminee;
use App\Events\PlacementValide;
use App\Events\SalonMisAJour;
use App\Events\TirEffectue;
use App\Events\TourPasse;
use App\Models\Partie;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Partie ABANDONNÉE : tous les humains sont partis depuis plus de 5 minutes →
 * la commande planifiée termine la partie SANS VAINQUEUR (equipe_gagnante = null).
 */
class PartieAbandonneeTest extends TestCase
{
    use OutilsMultijoueur, RefreshDatabase;

    private User $amiral;

    private User $moussaillon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->seed(CatalogueSeeder::class);
        $this->amiral = User::factory()->create(['pseudo' => 'Amiral', 'niveau' => 1, 'xp' => 0, 'monnaie' => 500]);
        $this->moussaillon = User::factory()->create(['pseudo' => 'Moussaillon', 'niveau' => 1, 'xp' => 0, 'monnaie' => 500]);
        Event::fake([PlacementValide::class, PartieDemarree::class, TirEffectue::class, PartieTerminee::class, TourPasse::class, SalonMisAJour::class]);
    }

    private function partie1v1(): Partie
    {
        $partie = $this->lancer($this->salonPret([1 => [$this->amiral], 2 => [$this->moussaillon]], 1));
        $this->placer($partie, $this->amiral)->assertOk();
        $this->placer($partie, $this->moussaillon)->assertOk();

        return $partie->fresh();
    }

    public function test_tout_le_monde_parti_depuis_5_minutes_la_partie_se_termine_sans_vainqueur(): void
    {
        $partie = $this->partie1v1();

        // 4 minutes : la commande fait seulement passer les tours
        $this->travel(240)->seconds();
        $this->artisan('parties:verifier-chronos')->assertExitCode(0);
        $this->assertSame('en_cours', $partie->fresh()->statut);

        // Plus de 5 minutes sans aucun signe de vie : la partie est close
        $this->travel(61)->seconds();
        $this->artisan('parties:verifier-chronos')
            ->expectsOutputToContain("Partie {$partie->id} : abandonnée")->assertExitCode(0);

        $partie->refresh();
        $this->assertSame('terminee', $partie->statut);
        $this->assertNull($partie->equipe_gagnante);
        $this->assertNull($partie->fin_tour_at);
        $this->assertSame('ouvert', $partie->salon->statut); // le salon se rouvre
        Event::assertDispatched(PartieTerminee::class, fn ($e) => $e->raison === 'abandonnee');

        // Aucune récompense de fin de partie
        $this->assertSame(500, $this->amiral->fresh()->monnaie);
        $this->assertSame(0, $this->participantDe($partie, $this->amiral)->xp_gagne);

        // Plus de tour qui avance : la commande ne touche plus à la partie
        $tour = $partie->numero_tour;
        $this->travel(600)->seconds();
        $this->artisan('parties:verifier-chronos')->assertExitCode(0);
        $this->assertSame($tour, $partie->fresh()->numero_tour);
    }

    public function test_un_seul_joueur_encore_la_suffit_a_garder_la_partie(): void
    {
        $partie = $this->partie1v1();
        $this->travel(301)->seconds();
        // Le Moussaillon envoie encore des heartbeats
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/presence", ['actif' => false])->assertOk();

        $this->artisan('parties:verifier-chronos')->assertExitCode(0);
        $this->assertSame('en_cours', $partie->fresh()->statut);
    }

    public function test_une_partie_contre_l_ia_n_est_jamais_close_ainsi(): void
    {
        $this->actingAs($this->amiral)->post('/parties/ia');
        $partie = Partie::latest('id')->first();
        $this->placer($partie, $this->amiral)->assertOk();
        $this->travel(3600)->seconds();

        $this->artisan('parties:verifier-chronos')->assertExitCode(0);
        $this->assertSame('en_cours', $partie->fresh()->statut);
    }

    public function test_ecran_de_fin_et_profil_gerent_la_partie_sans_vainqueur(): void
    {
        $partie = $this->partie1v1();
        $this->travel(301)->seconds();
        $this->artisan('parties:verifier-chronos');

        $this->actingAs($this->amiral)->get("/parties/{$partie->id}")->assertRedirect("/parties/{$partie->id}/fin");
        $this->actingAs($this->amiral)->get("/parties/{$partie->id}/fin")
            ->assertOk()->assertViewIs('jeu.sans-vainqueur')->assertSee('Partie abandonnée')->assertSee('sans vainqueur');

        $this->actingAs($this->amiral)->get('/profil')->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['parties'] === 1 && $s['victoires'] === 0 && $s['defaites'] === 0 && $s['sans_vainqueur'] === 1)
            ->assertSee('Abandonnée');
    }
}
