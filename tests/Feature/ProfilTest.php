<?php

namespace Tests\Feature;

use App\Models\Caisse;
use App\Models\Participant;
use App\Models\Partie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfilTest extends TestCase
{
    use RefreshDatabase;

    /** Crée une partie terminée contre l'IA ; $gagne = true si le joueur (équipe 1) l'emporte. */
    private function partieTerminee(User $joueur, bool $gagne, int $tirs, int $touches, int $serie): Participant
    {
        $partie = Partie::create([
            'mode' => 'ia', 'statut' => 'terminee', 'equipe_gagnante' => $gagne ? 1 : 2,
            'debut_at' => now()->subMinutes(5), 'fin_at' => now(),
        ]);
        Participant::create(['partie_id' => $partie->id, 'user_id' => null, 'equipe' => 2, 'est_ia' => true]);

        return Participant::create([
            'partie_id' => $partie->id, 'user_id' => $joueur->id, 'equipe' => 1,
            'nb_tirs' => $tirs, 'nb_touches' => $touches, 'meilleure_serie' => $serie,
        ]);
    }

    public function test_la_page_profil_affiche_les_statistiques(): void
    {
        $joueur = User::factory()->create(['pseudo' => 'Amiral', 'niveau' => 3, 'xp' => 0]);
        $p1 = $this->partieTerminee($joueur, true, 20, 10, 4);
        $this->partieTerminee($joueur, false, 20, 5, 7);
        $this->partieTerminee($joueur, true, 10, 5, 2);

        // Une caisse ramassée
        Caisse::create([
            'participant_id' => $p1->id, 'recupere_par_id' => $p1->id, 'equipe_cible' => 2,
            'x' => 0, 'y' => 0, 'gain_monnaie' => 50, 'gain_xp' => 10,
        ]);

        $reponse = $this->actingAs($joueur)->get(route('profil'))->assertOk();
        $reponse->assertSee('Amiral');

        // Les chiffres calculés par le contrôleur : 3 parties, 2 victoires, 1 défaite, 67 %, précision 20/50 = 40 %
        $stats = $reponse->viewData('stats');
        $this->assertSame(3, $stats['parties']);
        $this->assertSame(2, $stats['victoires']);
        $this->assertSame(1, $stats['defaites']);
        $this->assertEquals(67, $stats['ratio']);
        $this->assertEquals(40, $stats['precision']);
        $this->assertSame(7, $stats['meilleure_serie']);
        $this->assertSame(1, $stats['caisses']);

        $reponse->assertSee('contre IA')->assertSee('Victoire')->assertSee('Défaite');
    }

    public function test_les_parties_non_terminees_ne_comptent_pas(): void
    {
        $joueur = User::factory()->create(['niveau' => 1, 'xp' => 0]);
        $partie = Partie::create(['mode' => 'ia', 'statut' => 'en_cours']);
        Participant::create(['partie_id' => $partie->id, 'user_id' => $joueur->id, 'equipe' => 1]);

        $this->actingAs($joueur)->get(route('profil'))->assertOk();
        $this->assertSame(0, $this->actingAs($joueur)->get(route('profil'))->viewData('stats')['parties']);
    }

    public function test_les_pages_exigent_d_etre_connecte(): void
    {
        $this->get(route('profil'))->assertRedirect('/login');
        $this->get(route('boutique'))->assertRedirect('/login');
    }
}
