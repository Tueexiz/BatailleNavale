<?php

namespace Tests\Feature;

use App\Jeu\IntelligenceArtificielle;
use App\Jeu\MoteurDeJeu;
use App\Models\Arme;
use App\Models\Caisse;
use App\Models\ExemplaireArme;
use App\Models\Participant;
use App\Models\Partie;
use App\Models\TypeBateau;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartieIATest extends TestCase
{
    use RefreshDatabase;

    private User $joueur;

    protected function setUp(): void
    {
        parent::setUp();
        // Graine fixe : l'IA tire au hasard, mais toujours de la même façon dans les tests.
        // Sans ça, un test peut échouer "par malchance" (ex. l'IA coule le porte-avions en 5 tirs parfaits).
        mt_srand(2026);
        $this->seed(CatalogueSeeder::class);
        $this->joueur = User::factory()->create(['niveau' => 1, 'xp' => 0, 'monnaie' => 500]);
    }

    /** Flotte rangée en lignes : navire n°i sur la ligne 2i, à partir de x = 0. */
    private function flotteEnLignes(): array
    {
        return TypeBateau::orderBy('id')->get()->values()
            ->map(fn ($t, $i) => ['type_bateau_id' => $t->id, 'x' => 0, 'y' => $i * 2, 'orientation' => 'H'])->all();
    }

    private function caissesEnBas(): array
    {
        return [['x' => 9, 'y' => 9], ['x' => 8, 'y' => 9], ['x' => 7, 'y' => 9]];
    }

    /** Crée une partie, remplace la flotte aléatoire de l'IA par une flotte connue, et valide le placement du joueur. */
    private function partiePrete(): Partie
    {
        $this->actingAs($this->joueur)->post('/parties/ia');
        $partie = Partie::firstOrFail();

        $ia = $partie->participants()->where('est_ia', true)->first();
        $ia->navires()->delete();
        foreach ($this->flotteEnLignes() as $navire) {
            $ia->navires()->create($navire);
        }

        $this->postJson("/parties/{$partie->id}/placement", [
            'navires' => $this->flotteEnLignes(),
            'caisses' => $this->caissesEnBas(),
        ])->assertOk();

        return $partie->fresh();
    }

    private function moi(Partie $partie): Participant
    {
        return $partie->participants()->where('user_id', $this->joueur->id)->first();
    }

    public function test_creer_une_partie_contre_l_ia(): void
    {
        $this->actingAs($this->joueur)->post('/parties/ia')->assertRedirect();

        $partie = Partie::firstOrFail();
        $this->assertSame('placement', $partie->statut);
        $this->assertSame(2, $partie->participants()->count());

        // L'IA a déjà placé ses 5 navires et ses 3 caisses
        $ia = $partie->participants()->where('est_ia', true)->first();
        $this->assertSame(5, $ia->navires()->count());
        $this->assertSame(3, $ia->caissesPosees()->count());
        $this->assertTrue($ia->placement_valide);
    }

    public function test_un_placement_qui_chevauche_est_refuse(): void
    {
        $this->actingAs($this->joueur)->post('/parties/ia');
        $partie = Partie::firstOrFail();

        $navires = $this->flotteEnLignes();
        $navires[1]['y'] = 0; // le cuirassé sur la même ligne que le porte-avions

        $this->postJson("/parties/{$partie->id}/placement", ['navires' => $navires, 'caisses' => $this->caissesEnBas()])
            ->assertStatus(422)->assertJsonValidationErrors('navires');
    }

    public function test_un_navire_qui_depasse_est_refuse(): void
    {
        $this->actingAs($this->joueur)->post('/parties/ia');
        $partie = Partie::firstOrFail();

        $navires = $this->flotteEnLignes();
        $navires[0]['x'] = 7; // porte-avions de 5 cases à partir de x=7 : dépasse

        $this->postJson("/parties/{$partie->id}/placement", ['navires' => $navires, 'caisses' => $this->caissesEnBas()])
            ->assertStatus(422);
    }

    public function test_impossible_de_tirer_avant_la_fin_du_placement(): void
    {
        $this->actingAs($this->joueur)->post('/parties/ia');
        $partie = Partie::firstOrFail();

        $this->postJson("/parties/{$partie->id}/tirs", ['x' => 0, 'y' => 0])->assertStatus(422);
    }

    public function test_un_tir_touche_puis_l_ia_repond(): void
    {
        $partie = $this->partiePrete();
        $this->assertSame('en_cours', $partie->statut);

        $reponse = $this->postJson("/parties/{$partie->id}/tirs", ['x' => 0, 'y' => 0])->assertOk();

        $evenements = collect($reponse->json('evenements'))->where('type', 'tir');
        $this->assertSame('touche', $evenements->firstWhere('equipe', 1)['resultat']);
        $this->assertNotNull($evenements->firstWhere('equipe', 2), "L'IA a joué juste après");
        $this->assertTrue($reponse->json('etat.partie.monTour'));
    }

    public function test_on_ne_peut_pas_tirer_deux_fois_sur_la_meme_case(): void
    {
        $partie = $this->partiePrete();

        $this->postJson("/parties/{$partie->id}/tirs", ['x' => 5, 'y' => 1])->assertOk();
        $this->postJson("/parties/{$partie->id}/tirs", ['x' => 5, 'y' => 1])->assertStatus(422);
    }

    public function test_l_etat_ne_revele_pas_les_navires_ennemis(): void
    {
        $partie = $this->partiePrete();

        $etat = $this->postJson("/parties/{$partie->id}/tirs", ['x' => 9, 'y' => 1])->json('etat');

        $this->assertSame([], $etat['grilleEnnemie']['naviresCoules']);
        $this->assertArrayNotHasKey('navires', $etat['grilleEnnemie']);
    }

    public function test_ramasser_sa_caisse_donne_monnaie_et_xp_immediatement(): void
    {
        $partie = $this->partiePrete();

        // Le joueur a posé ses caisses en (9,9), (8,9), (7,9) sur la grille de l'IA : eau à cet endroit
        $reponse = $this->postJson("/parties/{$partie->id}/tirs", ['x' => 9, 'y' => 9])->assertOk();

        $tir = collect($reponse->json('evenements'))->firstWhere('equipe', 1);
        $this->assertSame('caisse', $tir['resultat']);
        $this->assertSame(500 + MoteurDeJeu::CAISSE_MONNAIE, $this->joueur->fresh()->monnaie);
        $this->assertSame(MoteurDeJeu::CAISSE_XP, $this->joueur->fresh()->xp);
        // Une caisse sur l'eau ne casse pas la série
        $this->assertSame(1, $reponse->json('etat.moi.serie'));
    }

    public function test_une_caisse_d_une_autre_partie_n_est_jamais_ramassee(): void
    {
        // Partie A : le joueur pose ses caisses en (9,9), (8,9), (7,9) et ne les ramasse pas
        $partieA = $this->partiePrete();

        // Partie B : un autre joueur, même équipe (1), caisses ailleurs
        $autre = User::factory()->create(['monnaie' => 500, 'xp' => 0]);
        $this->actingAs($autre)->post('/parties/ia');
        $partieB = Partie::where('id', '!=', $partieA->id)->firstOrFail();
        $ia = $partieB->participants()->where('est_ia', true)->first();
        $ia->navires()->delete();
        $ia->caissesPosees()->delete(); // sinon l'IA, qui tire au hasard, peut ramasser une des siennes
        foreach ($this->flotteEnLignes() as $navire) {
            $ia->navires()->create($navire);
        }
        $this->postJson("/parties/{$partieB->id}/placement", [
            'navires' => $this->flotteEnLignes(),
            'caisses' => [['x' => 9, 'y' => 7], ['x' => 8, 'y' => 7], ['x' => 7, 'y' => 7]],
        ])->assertOk();

        // Dans la partie B, tirer en (9,9) : c'est de l'eau, pas la caisse de la partie A
        $reponse = $this->postJson("/parties/{$partieB->id}/tirs", ['x' => 9, 'y' => 9])->assertOk();
        $tir = collect($reponse->json('evenements'))->firstWhere('equipe', 1);
        $this->assertSame('rate', $tir['resultat']);
        $this->assertSame(500, $autre->fresh()->monnaie);
        $this->assertSame(0, Caisse::whereNotNull('recupere_par_id')->count());
    }

    public function test_couler_toute_la_flotte_donne_la_victoire_et_les_recompenses(): void
    {
        $partie = $this->partiePrete();

        // Toutes les cases des navires de l'IA (lignes 0, 2, 4, 6, 8)
        foreach (TypeBateau::orderBy('id')->get()->values() as $i => $type) {
            for ($x = 0; $x < $type->taille; $x++) {
                $reponse = $this->postJson("/parties/{$partie->id}/tirs", ['x' => $x, 'y' => $i * 2]);
            }
        }

        $reponse->assertOk()->assertJsonPath('fin', route('parties.fin', $partie));
        $partie->refresh();
        $this->assertSame('terminee', $partie->statut);
        $this->assertSame(1, $partie->equipe_gagnante);

        $moi = $this->moi($partie);
        $this->assertSame(17, $moi->nb_touches); // 5 + 4 + 3 + 3 + 2
        // La victoire, plus la prime du niveau 2 (100 pièces)
        $this->assertSame(MoteurDeJeu::VICTOIRE['monnaie'] + User::primeDeNiveaux(1, 1), $moi->monnaie_gagnee);
        $this->assertSame(2, $this->joueur->fresh()->niveau);

        $this->get("/parties/{$partie->id}/fin")->assertOk()->assertSee('Victoire');
    }

    public function test_une_serie_de_3_touches_declenche_les_eclaireurs(): void
    {
        $partie = $this->partiePrete();

        foreach ([0, 1, 2] as $x) {
            $reponse = $this->postJson("/parties/{$partie->id}/tirs", ['x' => $x, 'y' => 0]);
        }

        $serie = collect($reponse->json('evenements'))->firstWhere('type', 'serie');
        $this->assertSame('Éclaireurs', $serie['nom']);
        $this->assertNotEmpty($reponse->json('etat.grilleEnnemie.revelees'));
    }

    public function test_une_arme_equipee_se_declenche_apres_sa_recharge(): void
    {
        // Le joueur a la "Salve en croix" (recharge 5) équipée sur son porte-avions
        $porteAvions = TypeBateau::where('nom', 'Porte-avions')->first();
        ExemplaireArme::create([
            'user_id' => $this->joueur->id,
            'arme_id' => Arme::where('effet', 'croix')->value('id'),
            'type_bateau_equipe_id' => $porteAvions->id,
        ]);
        $partie = $this->partiePrete();

        // 5 tirs normaux dans l'eau (ligne 9, pas de navire ni de caisse en x < 7)
        foreach (range(0, 4) as $x) {
            $etat = $this->postJson("/parties/{$partie->id}/tirs", ['x' => $x, 'y' => 9])->json('etat');
        }
        $this->assertSame('Salve en croix', $etat['prochaineArme']);

        // Le 6e tir est une salve en croix autour de (5, 5) : 5 cases touchées d'un coup
        $evenements = collect($this->postJson("/parties/{$partie->id}/tirs", ['x' => 5, 'y' => 5])->json('evenements'));
        $this->assertSame('arme', $evenements->first()['type']);
        $this->assertCount(5, $evenements->where('type', 'tir')->where('equipe', 1));
    }

    public function test_l_ia_vise_autour_d_une_touche(): void
    {
        $partie = $this->partiePrete();
        $ia = $partie->participants()->where('est_ia', true)->first();

        // L'IA a touché le porte-avions du joueur en (2, 0)
        $navire = $this->moi($partie)->navires()->orderBy('id')->first();
        $ia->tirs()->create(['navire_touche_id' => $navire->id, 'equipe_cible' => 1, 'x' => 2, 'y' => 0, 'resultat' => 'touche', 'numero_tour' => 1]);

        [$x, $y] = IntelligenceArtificielle::choisirCase($ia, new MoteurDeJeu($partie));

        $this->assertContains([$x, $y], [[1, 0], [3, 0], [2, 1]]);
    }

    public function test_un_autre_joueur_ne_peut_pas_voir_la_partie(): void
    {
        $partie = $this->partiePrete();

        $this->actingAs(User::factory()->create())->get("/parties/{$partie->id}")->assertForbidden();
    }
}
