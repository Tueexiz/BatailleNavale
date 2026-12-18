<?php

namespace Tests\Feature;

use App\Events\PartieDemarree;
use App\Events\PlacementValide;
use App\Events\SalonMisAJour;
use App\Events\TirEffectue;
use App\Jeu\Placement;
use App\Models\Navire;
use App\Models\Partie;
use App\Models\TypeBateau;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Chrono de PLACEMENT : 90 s en ligne, puis placement automatique des retardataires.
 * Le temps est gelé (freezeSecond) puis avancé avec travel() : pas d'attente réelle.
 */
class ChronoPlacementTest extends TestCase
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
        Event::fake([PlacementValide::class, PartieDemarree::class, TirEffectue::class, SalonMisAJour::class]);
    }

    private function partie1v1(): Partie
    {
        return $this->lancer($this->salonPret([1 => [$this->amiral], 2 => [$this->moussaillon]], 1));
    }

    public function test_une_partie_en_ligne_a_une_echeance_de_placement(): void
    {
        $partie = $this->partie1v1();
        $this->assertEquals(now()->addSeconds(90), $partie->fin_placement_at);

        // La page de placement et la page d'attente reçoivent le chrono
        $this->actingAs($this->amiral)->get("/parties/{$partie->id}/placement")
            ->assertOk()->assertViewHas('chrono', fn ($c) => $c['fin'] === now()->addSeconds(90)->getTimestampMs() && $c['duree'] === 90);
        $this->placer($partie, $this->amiral)->assertOk();
        $this->actingAs($this->amiral)->get("/parties/{$partie->id}")
            ->assertOk()->assertViewIs('jeu.attente')->assertViewHas('chrono', fn ($c) => $c !== null);
    }

    public function test_pas_de_chrono_de_placement_contre_l_ia(): void
    {
        $this->actingAs($this->amiral)->post('/parties/ia');
        $partie = Partie::latest('id')->first();

        $this->assertNull($partie->fin_placement_at);
        $this->actingAs($this->amiral)->get("/parties/{$partie->id}/placement")->assertViewHas('chrono', null);
        $this->travel(500)->seconds();
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/placement-expire")->assertStatus(422);
    }

    public function test_trop_tot_le_serveur_refuse(): void
    {
        $partie = $this->partie1v1();
        $this->travel(80)->seconds();

        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/placement-expire")->assertStatus(422);
        $this->assertSame('placement', $partie->fresh()->statut);
    }

    public function test_a_l_expiration_le_retardataire_est_place_au_hasard_et_la_partie_demarre(): void
    {
        $partie = $this->partie1v1();
        $this->placer($partie, $this->amiral)->assertOk();
        $this->travel(91)->seconds();

        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/placement-expire")
            ->assertOk()->assertJson(['redirection' => route('parties.show', $partie)]);

        $partie->refresh();
        $this->assertSame('en_cours', $partie->statut);
        $this->assertNull($partie->fin_placement_at);
        $this->assertEquals(now()->addSeconds(30), $partie->fin_tour_at); // le chrono du 1er tour part

        $moussaillon = $this->participantDe($partie, $this->moussaillon);
        $this->assertTrue($moussaillon->placement_valide);
        $this->assertTrue($moussaillon->effet('placement_auto'));
        $this->assertSame(TypeBateau::count(), $moussaillon->navires()->count());
        $this->assertSame(Placement::NB_CAISSES, $moussaillon->caissesPosees()->count());
        // L'Amiral, lui, a gardé son propre placement
        $this->assertFalse((bool) $this->participantDe($partie, $this->amiral)->effet('placement_auto', false));

        Event::assertDispatched(PlacementValide::class, fn ($e) => $e->participant->id === $moussaillon->id);
        Event::assertDispatched(PartieDemarree::class);

        // L'état du joueur le prévient
        $this->actingAs($this->moussaillon)->getJson("/parties/{$partie->id}/etat")->assertJsonPath('moi.placementAuto', true);
    }

    public function test_un_double_appel_ne_place_qu_une_fois(): void
    {
        $partie = $this->partie1v1();
        $this->travel(91)->seconds();

        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/placement-expire")->assertOk();
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/placement-expire")->assertStatus(422);

        $this->assertSame(2 * TypeBateau::count(), Navire::count());
    }

    public function test_seul_un_participant_peut_declencher_l_expiration(): void
    {
        $partie = $this->partie1v1();
        $this->travel(91)->seconds();

        $this->actingAs(User::factory()->create())->postJson("/parties/{$partie->id}/placement-expire")->assertForbidden();
        $this->assertSame('placement', $partie->fresh()->statut);
    }

    public function test_en_equipe_les_placements_automatiques_ne_chevauchent_pas_les_coequipiers(): void
    {
        [$a, $b, $c, $d] = User::factory()->count(4)->create()->all();
        $partie = $this->lancer($this->salonPret([1 => [$a, $b], 2 => [$c, $d]], 2));
        $this->placer($partie, $a)->assertOk(); // un seul joueur a validé
        $this->travel(91)->seconds();

        $this->actingAs($c)->postJson("/parties/{$partie->id}/placement-expire")->assertOk();
        $this->assertSame('en_cours', $partie->fresh()->statut);

        foreach ([1, 2] as $equipe) {
            $cases = [];
            $caisses = [];
            foreach ($partie->participants()->where('equipe', $equipe)->with('navires.typeBateau', 'caissesPosees')->get() as $p) {
                foreach ($p->navires as $navire) {
                    foreach ($navire->cases() as [$x, $y]) {
                        $this->assertTrue(Placement::dansLaGrille($x, $y, $partie->taille_grille));
                        $this->assertArrayNotHasKey("$x,$y", $cases, "Chevauchement dans l'équipe $equipe");
                        $cases["$x,$y"] = true;
                    }
                }
                foreach ($p->caissesPosees as $caisse) {
                    $this->assertArrayNotHasKey("{$caisse->x},{$caisse->y}", $caisses);
                    $caisses["{$caisse->x},{$caisse->y}"] = true;
                }
            }
            $this->assertCount(2 * Placement::NB_CAISSES, $caisses);
        }
    }

    public function test_la_commande_planifiee_gere_aussi_le_placement(): void
    {
        $partie = $this->partie1v1();

        $this->artisan('parties:verifier-chronos')->assertExitCode(0);
        $this->assertSame('placement', $partie->fresh()->statut); // pas encore l'heure

        $this->travel(91)->seconds();
        $this->artisan('parties:verifier-chronos')
            ->expectsOutputToContain("Partie {$partie->id} : placement automatique")->assertExitCode(0);
        $this->assertSame('en_cours', $partie->fresh()->statut);
        Event::assertDispatched(PartieDemarree::class);
    }

    public function test_quand_tout_le_monde_a_valide_l_echeance_disparait(): void
    {
        $partie = $this->partie1v1();
        $this->placer($partie, $this->amiral)->assertOk();
        $this->placer($partie, $this->moussaillon)->assertOk();

        $this->assertNull($partie->fresh()->fin_placement_at);
        $this->travel(91)->seconds();
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/placement-expire")->assertStatus(422);
    }
}
