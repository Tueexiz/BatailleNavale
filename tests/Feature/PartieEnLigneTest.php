<?php

namespace Tests\Feature;

use App\Events\PartieDemarree;
use App\Events\PartieTerminee;
use App\Events\PlacementValide;
use App\Events\TirEffectue;
use App\Models\Partie;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** 1v1 contre un joueur en ligne (temps réel avec Reverb). */
class PartieEnLigneTest extends TestCase
{
    use OutilsMultijoueur, RefreshDatabase;

    private User $amiral;

    private User $moussaillon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogueSeeder::class);
        $this->amiral = User::factory()->create(['pseudo' => 'Amiral', 'niveau' => 1, 'xp' => 0]);
        $this->moussaillon = User::factory()->create(['pseudo' => 'Moussaillon', 'niveau' => 1, 'xp' => 0]);
        Event::fake([PlacementValide::class, PartieDemarree::class, TirEffectue::class, PartieTerminee::class]);
    }

    /** Partie 1v1 lancée depuis un salon. L'Amiral (équipe 1) joue en premier. */
    private function partie1v1(bool $placer = true): Partie
    {
        $partie = $this->lancer($this->salonPret([1 => [$this->amiral], 2 => [$this->moussaillon]], 1));
        if ($placer) {
            $this->placer($partie, $this->amiral)->assertOk();
            $this->placer($partie, $this->moussaillon)->assertOk();
        }

        return $partie->fresh();
    }

    public function test_les_tirs_sont_bloques_tant_que_tous_n_ont_pas_place(): void
    {
        $partie = $this->partie1v1(placer: false);

        $this->placer($partie, $this->amiral)->assertOk();
        $this->assertSame('placement', $partie->fresh()->statut);
        Event::assertDispatched(PlacementValide::class, fn ($e) => $e->broadcastWith()['restants'] === 1);
        Event::assertNotDispatched(PartieDemarree::class);

        // L'Amiral attend : écran d'attente, et il ne peut pas tirer
        $this->actingAs($this->amiral)->get("/parties/{$partie->id}")->assertOk()->assertSee('En attente des autres joueurs');
        $this->postJson("/parties/{$partie->id}/tirs", ['x' => 0, 'y' => 0])->assertStatus(422);

        // Le Moussaillon valide à son tour : la partie démarre pour tout le monde
        $this->placer($partie, $this->moussaillon)->assertOk();
        $this->assertSame('en_cours', $partie->fresh()->statut);
        Event::assertDispatched(PartieDemarree::class, fn ($e) => $e->broadcastWith()['url'] === route('parties.show', $partie));
    }

    public function test_impossible_de_tirer_hors_de_son_tour(): void
    {
        $partie = $this->partie1v1();

        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/tirs", ['x' => 0, 'y' => 0])
            ->assertStatus(422)->assertJsonPath('errors.tir.0', 'Ce n\'est pas ton tour.');

        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/tirs", ['x' => 9, 'y' => 5])->assertOk()
            ->assertJsonPath('etat.partie.monTour', false)
            ->assertJsonPath('etat.partie.joueurActif.nom', 'Moussaillon');
        $this->postJson("/parties/{$partie->id}/tirs", ['x' => 9, 'y' => 6])->assertStatus(422);

        // Le tour est passé au Moussaillon
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/tirs", ['x' => 9, 'y' => 5])->assertOk();
    }

    public function test_tir_effectue_est_diffuse_sans_la_position_des_navires_non_coules(): void
    {
        $partie = $this->partie1v1();

        // L'Amiral touche le porte-avions du Moussaillon en (0, 0), sans le couler
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/tirs", ['x' => 0, 'y' => 0])->assertOk();

        Event::assertDispatched(TirEffectue::class, function (TirEffectue $e) use ($partie) {
            $donnees = $e->broadcastWith();
            $tir = $donnees['evenements'][0];

            return $e->broadcastOn()->name === "private-partie.{$partie->id}"
                && $tir['resultat'] === 'touche' && $tir['tireur'] === 'Amiral'
                && ! array_key_exists('navire', $tir)
                // Rien d'autre que les cases visées : pas de liste de navires, pas de flotte
                && ! str_contains(json_encode($donnees), 'flotte')
                && ! str_contains(json_encode($donnees), 'orientation');
        });
    }

    public function test_un_navire_coule_est_revele_dans_la_diffusion(): void
    {
        $partie = $this->partie1v1();

        // Le torpilleur (2 cases) du Moussaillon est en (0, 8) et (1, 8). Le Moussaillon tire dans l'eau entre-temps.
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/tirs", ['x' => 0, 'y' => 8]);
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/tirs", ['x' => 9, 'y' => 1]);
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/tirs", ['x' => 1, 'y' => 8])->assertOk();

        Event::assertDispatched(TirEffectue::class, fn (TirEffectue $e) => ($e->broadcastWith()['evenements'][0]['resultat'] ?? null) === 'coule'
            && $e->broadcastWith()['evenements'][0]['navire']['nom'] === 'Torpilleur');
    }

    public function test_chacun_recharge_son_propre_etat(): void
    {
        $partie = $this->partie1v1();
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/tirs", ['x' => 0, 'y' => 0]);

        $etat = $this->actingAs($this->moussaillon)->getJson("/parties/{$partie->id}/etat")->assertOk()->json();
        $this->assertTrue($etat['partie']['monTour']);
        $this->assertSame([['x' => 0, 'y' => 0, 'resultat' => 'touche']], $etat['grilleAlliee']['tirs']);
        $this->assertSame([], $etat['grilleEnnemie']['naviresCoules']);
        $this->assertCount(5, $etat['flotte']); // ma flotte, pas celle de l'Amiral

        $this->actingAs(User::factory()->create())->getJson("/parties/{$partie->id}/etat")->assertForbidden();
    }

    public function test_seuls_les_participants_peuvent_ecouter_le_canal_de_la_partie(): void
    {
        $partie = $this->partie1v1();
        $this->activerLaVraieAutorisationDesCanaux();

        $demande = ['socket_id' => '1234.5678', 'channel_name' => "private-partie.{$partie->id}"];

        $this->actingAs($this->amiral)->post('/broadcasting/auth', $demande)->assertOk()->assertJsonStructure(['auth']);
        $this->actingAs(User::factory()->create())->post('/broadcasting/auth', $demande)->assertForbidden();
    }

    public function test_seuls_les_membres_peuvent_rejoindre_le_canal_de_presence_du_salon(): void
    {
        $salon = $this->salonPret([1 => [$this->amiral], 2 => [$this->moussaillon]], 1);
        $this->activerLaVraieAutorisationDesCanaux();

        $demande = ['socket_id' => '1234.5678', 'channel_name' => "presence-salon.{$salon->id}"];

        $reponse = $this->actingAs($this->moussaillon)->post('/broadcasting/auth', $demande)->assertOk();
        $this->assertStringContainsString('Moussaillon', $reponse->json('channel_data'));
        $this->actingAs(User::factory()->create())->post('/broadcasting/auth', $demande)->assertForbidden();
    }

    public function test_abandon_defaite_pour_moi_victoire_pour_l_autre(): void
    {
        $partie = $this->partie1v1();

        $this->actingAs($this->moussaillon)->post("/parties/{$partie->id}/abandon")->assertRedirect("/parties/{$partie->id}/fin");

        $partie->refresh();
        $this->assertSame('terminee', $partie->statut);
        $this->assertSame(1, $partie->equipe_gagnante);
        Event::assertDispatched(PartieTerminee::class, fn ($e) => $e->broadcastWith()['par'] === 'Moussaillon');

        $this->get("/parties/{$partie->id}/fin")->assertOk()->assertSee('Défaite')->assertSee('Tu as abandonné');
        $this->actingAs($this->amiral)->get("/parties/{$partie->id}/fin")->assertOk()
            ->assertSee('Victoire')->assertSee('Moussaillon a abandonné')->assertSee('Retour au salon');

        // Le salon se rouvre pour une revanche, plus personne n'est « en partie »
        $this->assertSame('ouvert', $partie->salon->fresh()->statut);
        $this->assertSame('en_ligne', $this->amiral->fresh()->statut_presence);
    }

    /**
     * Les tests utilisent le diffuseur "null", qui accepte tout le monde.
     * Pour tester routes/channels.php, on passe sur le diffuseur Reverb (avec une fausse clé)
     * et on recharge la déclaration des canaux.
     */
    private function activerLaVraieAutorisationDesCanaux(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'cle-de-test',
            'broadcasting.connections.reverb.secret' => 'secret-de-test',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        require base_path('routes/channels.php');
    }
}
