<?php

namespace Tests\Feature;

use App\Models\Partie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_courbe_d_xp_est_progressive(): void
    {
        $this->assertSame(100, User::xpRequise(1));
        $this->assertSame(283, User::xpRequise(2));
        $this->assertGreaterThan(User::xpRequise(5), User::xpRequise(6));
    }

    public function test_gagner_de_l_xp_fait_monter_de_niveau(): void
    {
        $joueur = User::factory()->create(['niveau' => 1, 'xp' => 0]);

        // 100 XP pour passer niv. 2, puis 283 pour le niv. 3 → 450 XP = niv. 3 avec 67 XP
        $niveauxGagnes = $joueur->gagnerXp(450);

        $this->assertSame(2, $niveauxGagnes);
        $this->assertSame(3, $joueur->niveau);
        $this->assertSame(67, $joueur->xp);
    }

    public function test_la_grille_grandit_avec_le_nombre_de_joueurs(): void
    {
        $this->assertSame(10, Partie::tailleGrillePour(1));  // 1v1
        $this->assertSame(15, Partie::tailleGrillePour(2));  // 2v2
        $this->assertSame(40, Partie::tailleGrillePour(16)); // 16v16
    }
}
