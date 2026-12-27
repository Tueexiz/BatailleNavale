<?php

namespace Tests\Feature;

use App\Events\InvitationSalon;
use App\Events\PartieLancee;
use App\Events\PartieTerminee;
use App\Events\SalonMisAJour;
use App\Models\Partie;
use App\Models\Salon;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Revue de robustesse : un test par bug corrigé
 * (autorisations, double requête, requêtes N+1).
 */
class RobustesseTest extends TestCase
{
    use OutilsMultijoueur, RefreshDatabase;

    private User $hote;

    private User $invite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogueSeeder::class);
        $this->hote = User::factory()->create(['pseudo' => 'Amiral']);
        $this->invite = User::factory()->create(['pseudo' => 'Moussaillon']);
        Event::fake([SalonMisAJour::class, PartieLancee::class, InvitationSalon::class, PartieTerminee::class]);
    }

    /** Bug : n'importe qui pouvait « quitter » le salon d'un autre, ce qui faussait son statut de présence. */
    public function test_on_ne_peut_pas_quitter_un_salon_dont_on_n_est_pas_membre(): void
    {
        $salon = Salon::creerPar($this->hote, 1);
        $intrus = User::factory()->create();
        Salon::changerPresence([$intrus->id], 'en_partie');

        $this->actingAs($intrus)->post("/salons/{$salon->id}/quitter")->assertForbidden();
        $this->assertSame('en_partie', $intrus->fresh()->statut_presence);
    }

    /** Bug : l'hôte pouvait « expulser » un joueur absent du salon (son statut passait à en_ligne). */
    public function test_l_hote_ne_peut_pas_expulser_un_joueur_hors_du_salon(): void
    {
        $salon = Salon::creerPar($this->hote, 1);
        Salon::changerPresence([$this->invite->id], 'en_partie');

        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/expulser/{$this->invite->id}")
            ->assertStatus(422)->assertJsonValidationErrors('membre');
        $this->assertSame('en_partie', $this->invite->fresh()->statut_presence);
    }

    /** Bug : l'hôte pouvait expulser un joueur du salon en pleine partie. */
    public function test_pas_d_expulsion_pendant_une_partie(): void
    {
        $salon = $this->salonPret([1 => [$this->hote], 2 => [$this->invite]], 1);
        $this->lancer($salon);

        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/expulser/{$this->invite->id}")->assertStatus(422);
        $this->assertTrue($salon->aPourMembre($this->invite));
    }

    /** Double-clic sur « Lancer » : une seule partie (verrou sur le salon). */
    public function test_un_double_lancement_ne_cree_qu_une_partie(): void
    {
        $salon = $this->salonPret([1 => [$this->hote], 2 => [$this->invite]], 1);

        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/lancer")->assertOk();
        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/lancer")
            ->assertStatus(422)->assertJsonValidationErrors('lancement');
        $this->assertSame(1, Partie::count());
    }

    /** Un salon complet refuse le joueur suivant, même relu sous verrou. */
    public function test_la_derniere_place_ne_se_prend_qu_une_fois(): void
    {
        $salon = Salon::creerPar($this->hote, 1);
        $salon->ajouterMembre($this->invite);

        $this->actingAs(User::factory()->create())->from('/salons')->post('/salons/rejoindre', ['code' => $salon->code])
            ->assertSessionHasErrors('code');
        $this->assertSame(2, $salon->membres()->count());
    }

    /** N+1 : l'écran de fin chargeait les navires de chaque adversaire avec une requête à part. */
    public function test_l_ecran_de_fin_charge_les_navires_en_une_requete(): void
    {
        [$a2, $b1, $b2] = User::factory()->count(3)->create()->all();
        $partie = $this->lancer($this->salonPret([1 => [$this->hote, $a2], 2 => [$b1, $b2]], 2));
        $this->actingAs($this->hote)->post("/parties/{$partie->id}/abandon");

        $requetesNavires = 0;
        DB::listen(function ($requete) use (&$requetesNavires) {
            if (str_contains($requete->sql, 'from "navires"')) {
                $requetesNavires++;
            }
        });
        $this->actingAs($b1->fresh())->get("/parties/{$partie->id}/fin")->assertOk()->assertViewIs('jeu.victoire');

        $this->assertLessThanOrEqual(2, $requetesNavires); // tous les navires + ceux du joueur, quel que soit le nombre d'adversaires
    }

    /** Un joueur ne peut ni voir ni jouer la partie d'un autre. */
    public function test_un_intrus_ne_peut_pas_agir_sur_la_partie_des_autres(): void
    {
        $partie = $this->lancer($this->salonPret([1 => [$this->hote], 2 => [$this->invite]], 1));
        $intrus = User::factory()->create();
        $this->actingAs($intrus);

        foreach (['placement', 'etat', 'allies', 'fin', ''] as $page) {
            $this->get(rtrim("/parties/{$partie->id}/{$page}", '/'))->assertForbidden();
        }
        foreach (['placement', 'tirs', 'abandon', 'temps-ecoule', 'placement-expire', 'presence', 'forfait'] as $action) {
            $this->postJson("/parties/{$partie->id}/{$action}", ['x' => 0, 'y' => 0])->assertForbidden();
        }
        $this->assertSame('placement', $partie->fresh()->statut);
    }

    /** Deux joueurs écrivent en même temps : le second doit attendre, pas échouer (« database is locked »). */
    public function test_une_transaction_reserve_l_ecriture_des_le_debut(): void
    {
        $fichier = tempnam(sys_get_temp_dir(), 'bataille');
        config(['database.connections.essai' => ['database' => $fichier] + config('database.connections.sqlite')]);
        $base = \Illuminate\Support\Facades\DB::connection('essai');
        $base->statement('create table migrations (batch integer)');
        $autre = new \PDO("sqlite:$fichier", options: [\PDO::ATTR_TIMEOUT => 0]);

        $base->beginTransaction();
        try {
            $autre->exec('insert into migrations values (1)');
            $this->fail("L'autre joueur aurait dû attendre.");
        } catch (\PDOException $e) {
            $this->assertStringContainsString('locked', $e->getMessage());
        }
        $base->commit();
        $this->assertSame(1, $autre->exec('insert into migrations values (1)'));

        $base->disconnect();
        unset($autre);
        @unlink($fichier);
    }
}
