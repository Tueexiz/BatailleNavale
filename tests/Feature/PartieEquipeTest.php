<?php

namespace Tests\Feature;

use App\Jeu\MoteurDeJeu;
use App\Models\Arme;
use App\Models\Caisse;
use App\Models\ExemplaireArme;
use App\Models\Partie;
use App\Models\TypeBateau;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Mode équipes (phase 2). Ici en 2v2 :
 *   équipe 1 = A1, A2 ; équipe 2 = B1, B2.
 * Chaque équipe a UNE grande grille commune, avec une flotte par joueur.
 */
class PartieEquipeTest extends TestCase
{
    use OutilsMultijoueur, RefreshDatabase;

    private User $a1;

    private User $a2;

    private User $b1;

    private User $b2;

    protected function setUp(): void
    {
        parent::setUp();
        mt_srand(2026);
        $this->seed(CatalogueSeeder::class);
        foreach (['a1', 'a2', 'b1', 'b2'] as $nom) {
            $this->$nom = User::factory()->create(['pseudo' => strtoupper($nom), 'niveau' => 1, 'xp' => 0]);
        }
    }

    private function partie2v2(bool $placer = true): Partie
    {
        $partie = $this->lancer($this->salonPret([1 => [$this->a1, $this->a2], 2 => [$this->b1, $this->b2]], 2));

        if ($placer) {
            // Sur chaque grille commune : le 1er joueur à gauche (colonnes 0 à 4), le 2e à droite (colonnes 6 à 10)
            $this->placer($partie, $this->a1, 0)->assertOk();
            $this->placer($partie, $this->a2, 6)->assertOk();
            $this->placer($partie, $this->b1, 0)->assertOk();
            $this->placer($partie, $this->b2, 6)->assertOk();
        }

        return $partie->fresh();
    }

    private function joueurActif(Partie $partie): User
    {
        return (new MoteurDeJeu($partie->fresh()))->participantActif()->user;
    }

    public function test_la_grille_grandit_avec_le_nombre_de_joueurs(): void
    {
        $this->assertSame(10, Partie::tailleGrillePour(1));
        $this->assertSame(15, Partie::tailleGrillePour(2));   // ceil(10 × √2) = ceil(14,14)
        $this->assertSame(40, Partie::tailleGrillePour(16));  // ceil(10 × √16)

        $partie = $this->partie2v2(placer: false);
        $this->assertSame('equipe', $partie->mode);
        $this->assertSame(15, $partie->taille_grille);
    }

    public function test_l_ordre_des_tours_alterne_les_equipes(): void
    {
        $partie = $this->partie2v2();

        // ordre_tour : E1 joueur 1, E2 joueur 1, E1 joueur 2, E2 joueur 2
        $participants = $partie->participants()->orderBy('ordre_tour')->get();
        $this->assertSame([$this->a1->id, $this->b1->id, $this->a2->id, $this->b2->id], $participants->pluck('user_id')->all());
        $this->assertSame([1, 2, 1, 2], $participants->pluck('equipe')->all());

        // Pendant la partie : A1 → B1 → A2 → B2 → A1 (tirs dans l'eau, ligne 14)
        $attendus = [$this->a1, $this->b1, $this->a2, $this->b2, $this->a1];
        foreach ($attendus as $i => $joueur) {
            $this->assertTrue($this->joueurActif($partie)->is($joueur), "Tour $i : c'est à {$joueur->pseudo}");
            // Un coéquipier ne peut pas jouer à sa place
            $coequipier = $joueur->is($this->a1) ? $this->a2 : ($joueur->is($this->a2) ? $this->a1 : ($joueur->is($this->b1) ? $this->b2 : $this->b1));
            $this->actingAs($coequipier)->postJson("/parties/{$partie->id}/tirs", ['x' => $i, 'y' => 14])->assertStatus(422);

            $this->actingAs($joueur)->postJson("/parties/{$partie->id}/tirs", ['x' => $i, 'y' => 14])->assertOk();
        }
    }

    public function test_un_coequipier_ne_peut_pas_chevaucher_ma_flotte(): void
    {
        $partie = $this->partie2v2(placer: false);
        $this->placer($partie, $this->a1, 0)->assertOk();

        // Même position que A1 sur la grille commune de l'équipe 1 : refusé
        $this->placer($partie, $this->a2, 0, [['x' => 6, 'y' => 9], ['x' => 7, 'y' => 9], ['x' => 8, 'y' => 9]])
            ->assertStatus(422)->assertJsonPath('errors.navires.0', 'Le Porte-avions chevauche le navire d\'un coéquipier.');

        // Une caisse sur la même case qu'une caisse de A1 : refusé aussi
        $this->placer($partie, $this->a2, 6, [['x' => 0, 'y' => 9], ['x' => 7, 'y' => 9], ['x' => 8, 'y' => 9]])
            ->assertStatus(422)->assertJsonValidationErrors('caisses');

        // L'autre équipe a sa propre grille : B1 peut utiliser les mêmes cases que A1
        $this->placer($partie, $this->b1, 0)->assertOk();
        $this->placer($partie, $this->a2, 6)->assertOk();
    }

    public function test_les_coequipiers_voient_leurs_navires_mais_pas_ceux_des_adversaires(): void
    {
        $partie = $this->partie2v2();

        $etat = $this->actingAs($this->a1)->getJson("/parties/{$partie->id}/etat")->json();
        $this->assertCount(5, $etat['flotte']);
        $this->assertCount(5, $etat['flotteAlliee']); // les navires de A2
        $this->assertSame([], $etat['grilleEnnemie']['naviresCoules']);
        $this->assertCount(6, $etat['grilleEnnemie']['caisses']); // les caisses de toute l'équipe
        $this->assertCount(4, $etat['participants']);
    }

    public function test_les_cases_revelees_par_un_sonar_sont_partagees_avec_les_coequipiers(): void
    {
        // A1 a un Sonar équipé sur son premier navire, déjà chargé
        $premierType = TypeBateau::orderBy('id')->first();
        ExemplaireArme::create([
            'user_id' => $this->a1->id,
            'arme_id' => Arme::where('effet', 'sonar_3x3')->value('id'),
            'type_bateau_equipe_id' => $premierType->id,
        ]);
        $partie = $this->partie2v2();
        $navire = $this->participantDe($partie, $this->a1)->navires()->where('type_bateau_id', $premierType->id)->first();
        $navire->update(['compteur_recharge' => 99]);

        // A1 tire en (1, 1) : le sonar révèle la zone 3×3 autour (la flotte de B1 est sur la ligne 0)
        $this->actingAs($this->a1)->postJson("/parties/{$partie->id}/tirs", ['x' => 1, 'y' => 1])->assertOk();

        $revelees = fn (User $joueur) => collect($this->actingAs($joueur)->getJson("/parties/{$partie->id}/etat")->json('grilleEnnemie.revelees'));
        // A1 et son coéquipier A2 voient les mêmes 9 cases (ligne 0 occupée, ligne 2 aussi)
        $this->assertCount(9, $revelees($this->a1));
        $this->assertEqualsCanonicalizing($revelees($this->a1)->all(), $revelees($this->a2)->all());
        $this->assertTrue($revelees($this->a2)->firstWhere(fn ($r) => $r['x'] === 0 && $r['y'] === 0)['occupe']);
        // Les adversaires, eux, ne reçoivent rien
        $this->assertCount(0, $revelees($this->b1));
    }

    public function test_un_coequipier_ramasse_la_caisse_qu_il_tire(): void
    {
        $partie = $this->partie2v2();

        // A1 tire dans l'eau, B1 aussi, puis A2 tire sur une caisse posée par A1 en (0, 9)
        $this->actingAs($this->a1)->postJson("/parties/{$partie->id}/tirs", ['x' => 14, 'y' => 14]);
        $this->actingAs($this->b1)->postJson("/parties/{$partie->id}/tirs", ['x' => 14, 'y' => 14]);
        $reponse = $this->actingAs($this->a2)->postJson("/parties/{$partie->id}/tirs", ['x' => 0, 'y' => 9])->assertOk();

        $this->assertSame('caisse', $reponse->json('evenements.0.resultat'));
        $caisse = Caisse::where('x', 0)->where('y', 9)->where('equipe_cible', 2)->first();
        $this->assertSame($this->participantDe($partie, $this->a1)->id, $caisse->participant_id); // posée par A1
        $this->assertSame($this->participantDe($partie, $this->a2)->id, $caisse->recupere_par_id); // ramassée par A2
        $this->assertSame(500 + MoteurDeJeu::CAISSE_MONNAIE, $this->a2->fresh()->monnaie);
    }

    /**
     * Victoire quand TOUTES les flottes de l'équipe adverse sont coulées.
     * Règle choisie : un joueur dont la flotte est coulée CONTINUE de tirer à son tour
     * (il aide encore son équipe ; il perd seulement ses armes spéciales).
     */
    public function test_victoire_quand_toute_l_equipe_adverse_est_coulee(): void
    {
        $partie = $this->partie2v2();

        // L'équipe 1 vise d'abord la flotte de B1 (colonnes 0 à 4), puis celle de B2 (colonnes 6 à 10).
        // L'équipe 2 tire dans l'eau (lignes 10 à 14).
        $ciblesEquipe1 = array_merge($this->casesDeLaFlotte(0), $this->casesDeLaFlotte(6));
        $eau = [];
        for ($y = 10; $y < 15; $y++) {
            for ($x = 0; $x < 15; $x++) {
                $eau[] = [$x, $y];
            }
        }

        $b1 = $this->participantDe($partie, $this->b1);
        $flotteB1CouleeEnCours = false;
        $b1ATireApres = false;

        while ($partie->fresh()->statut === 'en_cours') {
            $actif = (new MoteurDeJeu($partie->fresh()))->participantActif();
            [$x, $y] = $actif->equipe === 1 ? array_shift($ciblesEquipe1) : array_shift($eau);

            if ($actif->id === $b1->id && $flotteB1CouleeEnCours) {
                $b1ATireApres = true; // B1 n'a plus de navire, mais c'est encore à lui de jouer
            }
            $this->actingAs($actif->user)->postJson("/parties/{$partie->id}/tirs", ['x' => $x, 'y' => $y])->assertOk();

            if ($b1->navires()->where('est_coule', false)->doesntExist() && $partie->fresh()->statut === 'en_cours') {
                $flotteB1CouleeEnCours = true; // une flotte coulée ne suffit pas : B2 est encore à flot
            }
        }

        $partie->refresh();
        $this->assertTrue($flotteB1CouleeEnCours, 'La partie continue après la première flotte coulée');
        $this->assertTrue($b1ATireApres, 'Un joueur sans navire continue de tirer à son tour');
        $this->assertSame('terminee', $partie->statut);
        $this->assertSame(1, $partie->equipe_gagnante);
        $this->assertSame([], $ciblesEquipe1, 'Il a fallu couler les 10 navires adverses');

        $this->actingAs($this->a2)->get("/parties/{$partie->id}/fin")->assertOk()->assertSee('Victoire')->assertSee('B1, B2');
        $this->actingAs($this->b2)->get("/parties/{$partie->id}/fin")->assertOk()->assertSee('Défaite')->assertSee('La flotte de ton équipe a sombré');
    }

    public function test_les_ia_jouent_leur_tour_entre_les_humains(): void
    {
        // A1 + une IA contre B1 + une IA. Ordre : A1, B1, IA (équipe 1), IA (équipe 2)
        $partie = $this->lancer($this->salonPret([1 => [$this->a1], 2 => [$this->b1]], 2), avecIa: true);
        // Les IA ont placé au hasard : on range leurs flottes et leurs caisses à droite pour laisser la gauche aux humains
        foreach ($partie->participants()->where('est_ia', true)->get() as $ia) {
            $ia->navires()->delete();
            foreach ($this->flotteEnLignes(6) as $navire) {
                $ia->navires()->create($navire);
            }
            $ia->caissesPosees()->each(fn ($caisse, $i) => $caisse->update(['x' => 6 + $i, 'y' => 12]));
        }
        $this->placer($partie, $this->a1, 0)->assertOk();
        $this->placer($partie, $this->b1, 0)->assertOk();
        $this->assertSame('en_cours', $partie->fresh()->statut);

        $this->actingAs($this->a1)->postJson("/parties/{$partie->id}/tirs", ['x' => 14, 'y' => 14])->assertOk();
        $evenements = $this->actingAs($this->b1)->postJson("/parties/{$partie->id}/tirs", ['x' => 14, 'y' => 14])->assertOk()->json('evenements');

        // Après B1, les deux IA ont tiré dans la même requête, puis c'est de nouveau à A1
        $tireurs = collect($evenements)->where('type', 'tir')->pluck('tireur')->unique()->values()->all();
        $this->assertSame(['B1', 'IA 3', 'IA 4'], $tireurs);
        $this->assertTrue($this->joueurActif($partie)->is($this->a1));
    }

    public function test_l_abandon_d_un_joueur_fait_perdre_son_equipe(): void
    {
        $partie = $this->partie2v2();

        $this->actingAs($this->b2)->post("/parties/{$partie->id}/abandon")->assertRedirect();

        $this->assertSame(1, $partie->fresh()->equipe_gagnante);
        $this->actingAs($this->b1)->get("/parties/{$partie->id}/fin")->assertSee('Défaite')->assertSee('B2 a abandonné');
    }
}
