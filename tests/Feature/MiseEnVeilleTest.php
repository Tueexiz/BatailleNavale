<?php

namespace Tests\Feature;

use App\Events\PartieDemarree;
use App\Events\PartieTerminee;
use App\Events\PlacementValide;
use App\Events\SalonMisAJour;
use App\Events\TirEffectue;
use App\Events\TourPasse;
use App\Models\Partie;
use App\Models\Salon;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Mise en veille du navigateur et « départ propre » (resources/js/presence.js) :
 * à la fermeture de la page, le navigateur envoie { depart: true } (fetch keepalive) ;
 * le serveur laisse alors 10 s pour revenir au lieu de 60 s.
 */
class MiseEnVeilleTest extends TestCase
{
    use OutilsMultijoueur, RefreshDatabase;

    private User $amiral;

    private User $moussaillon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->seed(CatalogueSeeder::class);
        $this->amiral = User::factory()->create(['pseudo' => 'Amiral']);
        $this->moussaillon = User::factory()->create(['pseudo' => 'Moussaillon']);
        Event::fake([PlacementValide::class, PartieDemarree::class, TirEffectue::class, PartieTerminee::class, TourPasse::class, SalonMisAJour::class]);
    }

    private function partie1v1(): Partie
    {
        $partie = $this->lancer($this->salonPret([1 => [$this->amiral], 2 => [$this->moussaillon]], 1));
        $this->placer($partie, $this->amiral)->assertOk();
        $this->placer($partie, $this->moussaillon)->assertOk();

        return $partie->fresh();
    }

    public function test_page_de_partie_fermee_le_forfait_est_possible_apres_10_s(): void
    {
        $partie = $this->partie1v1();

        // Le Moussaillon ferme l'onglet : départ signalé
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/presence", ['depart' => true])->assertOk();

        $forfait = $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/presence")->json('forfait');
        $this->assertFalse($forfait['possible']);
        $this->assertSame(now()->addSeconds(10)->getTimestampMs(), $forfait['possibleA']);

        $this->travel(11)->seconds();
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/forfait")->assertOk();
    }

    public function test_un_simple_rechargement_de_page_annule_le_depart(): void
    {
        $partie = $this->partie1v1();
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/presence", ['depart' => true])->assertOk();

        // La page rechargée envoie tout de suite un heartbeat
        $this->travel(2)->seconds();
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/presence", ['actif' => false])->assertOk();

        $this->travel(20)->seconds();
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/forfait")->assertStatus(422);
    }

    public function test_onglet_ferme_le_membre_du_salon_part_apres_10_s(): void
    {
        $salon = Salon::creerPar($this->amiral, 1);
        $salon->ajouterMembre($this->moussaillon);
        $this->actingAs($this->amiral)->postJson('/presence')->assertOk();

        // Le Moussaillon ferme son dernier onglet du site
        $this->actingAs($this->moussaillon)->postJson('/presence', ['depart' => true])->assertOk();
        $this->assertTrue($salon->aPourMembre($this->moussaillon));

        $this->travel(11)->seconds();
        $this->actingAs($this->amiral)->postJson("/salons/{$salon->id}/presence")->assertOk();
        $this->assertFalse($salon->aPourMembre($this->moussaillon));
    }

    public function test_changer_de_page_ne_fait_pas_quitter_le_salon(): void
    {
        $salon = Salon::creerPar($this->amiral, 1);
        $salon->ajouterMembre($this->moussaillon);

        // pagehide de la page du salon, puis la page d'accueil envoie son heartbeat immédiat
        $this->actingAs($this->moussaillon)->postJson('/presence', ['depart' => true])->assertOk();
        $this->actingAs($this->moussaillon)->postJson('/presence')->assertOk();

        $this->travel(30)->seconds();
        $this->actingAs($this->amiral)->postJson("/salons/{$salon->id}/presence")->assertOk();
        $this->assertTrue($salon->aPourMembre($this->moussaillon));
    }
}
