<?php

namespace Tests\Feature;

use App\Events\InvitationSalon;
use App\Events\PartieLancee;
use App\Events\SalonMisAJour;
use App\Models\Partie;
use App\Models\Salon;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Maquette 06 : le salon multijoueur. */
class SalonTest extends TestCase
{
    use OutilsMultijoueur, RefreshDatabase;

    private User $hote;

    private User $invite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CatalogueSeeder::class);
        $this->hote = User::factory()->create(['pseudo' => 'Amiral', 'niveau' => 1, 'xp' => 0]);
        $this->invite = User::factory()->create(['pseudo' => 'Moussaillon', 'niveau' => 1, 'xp' => 0]);
        // On intercepte les diffusions Reverb pour pouvoir les vérifier
        Event::fake([SalonMisAJour::class, PartieLancee::class, InvitationSalon::class]);
    }

    private function creerSalon(int $tailleEquipe = 1): Salon
    {
        $this->actingAs($this->hote)->post('/salons', ['taille_equipe' => $tailleEquipe])->assertRedirect();

        return Salon::latest('id')->firstOrFail();
    }

    public function test_creer_un_salon(): void
    {
        $salon = $this->creerSalon(3);

        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $salon->code);
        $this->assertSame($this->hote->id, $salon->hote_id);
        $this->assertSame(3, $salon->taille_equipe);
        $this->assertSame(1, $salon->membres()->first()->pivot->equipe);
        $this->assertSame('en_salon', $this->hote->fresh()->statut_presence);

        $this->get("/salons/{$salon->id}")->assertOk()->assertSee($salon->code)->assertSee('x-data="salon(', false);
    }

    /* ---------------- Salon privé ---------------- */

    public function test_creer_un_salon_prive_avec_la_case_a_cocher(): void
    {
        $this->actingAs($this->hote)->post('/salons', ['taille_equipe' => 1, 'est_prive' => '1'])->assertRedirect();
        $salon = Salon::latest('id')->firstOrFail();

        $this->assertTrue($salon->est_prive);
        $this->get("/salons/{$salon->id}")->assertOk()->assertSee('privé');
        // Par défaut (case non cochée), un salon est public
        $this->assertFalse($this->creerSalon()->est_prive);
    }

    public function test_un_salon_prive_n_apparait_pas_dans_la_liste_publique(): void
    {
        $prive = Salon::creerPar($this->hote, 1, estPrive: true);
        $public = Salon::creerPar(User::factory()->create(), 1);

        $this->actingAs($this->invite)->get('/salons')->assertOk()
            ->assertViewHas('salonsOuverts', fn ($salons) => $salons->contains('id', $public->id) && ! $salons->contains('id', $prive->id));
    }

    public function test_un_salon_prive_ne_se_rejoint_pas_depuis_la_liste(): void
    {
        $salon = Salon::creerPar($this->hote, 1, estPrive: true);

        $this->actingAs($this->invite)->from('/salons')->post("/salons/{$salon->id}/rejoindre")
            ->assertRedirect('/salons')->assertSessionHasErrors('code');
        $this->assertFalse($salon->aPourMembre($this->invite));
    }

    public function test_un_salon_prive_se_rejoint_par_code_ou_invitation(): void
    {
        $salon = Salon::creerPar($this->hote, 1, estPrive: true);

        // L'invitation contient le code ; le bouton « Rejoindre » de l'encart l'envoie à /salons/rejoindre
        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/inviter", ['pseudo' => 'Moussaillon'])->assertOk();
        Event::assertDispatched(InvitationSalon::class, fn ($e) => $e->broadcastWith()['code'] === $salon->code);

        $this->actingAs($this->invite)->post('/salons/rejoindre', ['code' => $salon->code])->assertRedirect("/salons/{$salon->id}");
        $this->assertTrue($salon->aPourMembre($this->invite));
    }

    /* ---------------- Inviter un ami depuis la liste ---------------- */

    public function test_le_salon_liste_mes_amis_en_ligne_a_inviter(): void
    {
        $salon = $this->creerSalon();
        $absent = User::factory()->create(['pseudo' => 'Vigie']); // ami, mais hors ligne
        foreach ([$this->invite, $absent] as $ami) {
            $this->hote->demandesEnvoyees()->attach($ami->id, ['statut' => 'acceptee']);
        }
        $this->invite->noterActivite(forcer: true); // le Moussaillon est en ligne

        $this->actingAs($this->hote)->get("/salons/{$salon->id}")->assertOk()
            ->assertViewHas('amis', fn ($amis) => count($amis) === 1 && $amis[0]['pseudo'] === 'Moussaillon' && ! $amis[0]['dansLeSalon']);

        // Le heartbeat du salon renvoie aussi la liste (rafraîchie toutes les 15 s)
        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/presence")->assertOk()
            ->assertJsonPath('amis.0.pseudo', 'Moussaillon')->assertJsonCount(1, 'amis');

        // Le bouton « Inviter » utilise la route salons.inviter
        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/inviter", ['pseudo' => 'Moussaillon'])->assertOk();
        Event::assertDispatched(InvitationSalon::class, fn ($e) => $e->invite->is($this->invite));

        // Une fois dans le salon, il est signalé (plus de bouton « Inviter »)
        $salon->ajouterMembre($this->invite);
        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/presence")->assertJsonPath('amis.0.dansLeSalon', true);
    }

    public function test_l_encart_des_invitations_est_sur_toutes_les_pages(): void
    {
        $this->actingAs($this->invite);
        foreach (['/accueil', '/profil', '/boutique', '/salons', '/regles'] as $page) {
            $this->get($page)->assertOk()->assertSee('x-data="invitations('.$this->invite->id, false);
        }
    }

    public function test_rejoindre_par_code_place_dans_l_equipe_la_moins_remplie(): void
    {
        $salon = $this->creerSalon();

        $this->actingAs($this->invite)->post('/salons/rejoindre', ['code' => strtolower($salon->code)])
            ->assertRedirect("/salons/{$salon->id}");

        $this->assertSame(2, $salon->membres()->where('users.id', $this->invite->id)->first()->pivot->equipe);
        // Les autres membres sont prévenus en direct
        Event::assertDispatched(SalonMisAJour::class, fn ($e) => count($e->broadcastWith()['salon']['membres']) === 2);
    }

    public function test_un_code_inconnu_est_refuse(): void
    {
        $this->actingAs($this->invite)->post('/salons/rejoindre', ['code' => 'ZZZZZZ'])->assertSessionHasErrors('code');
    }

    public function test_la_liste_montre_les_salons_ouverts_et_on_peut_les_rejoindre(): void
    {
        $salon = $this->creerSalon(2);

        $this->actingAs($this->invite)->get('/salons')->assertOk()->assertSee('Salon de')->assertSee($salon->code);
        $this->post("/salons/{$salon->id}/rejoindre")->assertRedirect("/salons/{$salon->id}");
        $this->assertTrue($salon->aPourMembre($this->invite));
    }

    public function test_un_salon_complet_refuse_les_nouveaux(): void
    {
        $salon = $this->creerSalon();
        $this->actingAs($this->invite)->post("/salons/{$salon->id}/rejoindre");

        $this->actingAs(User::factory()->create())->post("/salons/{$salon->id}/rejoindre")->assertSessionHasErrors('code');
        $this->assertSame(2, $salon->membres()->count());
    }

    public function test_quitter_transfere_l_hote_puis_ferme_le_salon(): void
    {
        $salon = $this->creerSalon();
        $this->actingAs($this->invite)->post("/salons/{$salon->id}/rejoindre");

        $this->actingAs($this->hote)->post("/salons/{$salon->id}/quitter")->assertRedirect('/salons');
        $this->assertSame($this->invite->id, $salon->fresh()->hote_id, "L'hôte est transféré");
        $this->assertSame('en_ligne', $this->hote->fresh()->statut_presence);

        $this->actingAs($this->invite)->post("/salons/{$salon->id}/quitter");
        $this->assertSame('ferme', $salon->fresh()->statut);
    }

    public function test_changer_d_equipe_et_se_mettre_pret(): void
    {
        $salon = $this->creerSalon(2);

        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/equipe")->assertOk()->assertJsonPath('membres.0.equipe', 2);
        $this->postJson("/salons/{$salon->id}/pret")->assertOk()->assertJsonPath('membres.0.pret', true);
        $this->postJson("/salons/{$salon->id}/pret")->assertOk()->assertJsonPath('membres.0.pret', false);
    }

    public function test_seul_l_hote_peut_expulser(): void
    {
        $salon = $this->creerSalon();
        $this->actingAs($this->invite)->post("/salons/{$salon->id}/rejoindre");

        $this->postJson("/salons/{$salon->id}/expulser/{$this->hote->id}")->assertForbidden();
        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/expulser/{$this->invite->id}")->assertOk();
        $this->assertFalse($salon->aPourMembre($this->invite));
    }

    public function test_impossible_de_lancer_si_tout_le_monde_n_est_pas_pret(): void
    {
        $salon = $this->creerSalon();
        $this->actingAs($this->invite)->post("/salons/{$salon->id}/rejoindre");
        $this->postJson("/salons/{$salon->id}/pret"); // seul l'invité est prêt

        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/lancer")
            ->assertStatus(422)->assertJsonPath('errors.lancement.0', 'Tous les joueurs ne sont pas prêts.');
        $this->assertSame(0, Partie::count());
    }

    public function test_impossible_de_lancer_si_les_equipes_sont_incompletes(): void
    {
        $salon = $this->salonPret([1 => [$this->hote], 2 => []], 1);

        $this->actingAs($this->hote)->postJson("/salons/{$salon->id}/lancer")->assertStatus(422);
    }

    public function test_seul_l_hote_peut_lancer(): void
    {
        $salon = $this->salonPret([1 => [$this->hote], 2 => [$this->invite]], 1);

        $this->actingAs($this->invite)->postJson("/salons/{$salon->id}/lancer")->assertForbidden();
    }

    public function test_le_lancement_cree_la_partie_et_les_participants(): void
    {
        $salon = $this->salonPret([1 => [$this->hote], 2 => [$this->invite]], 1);

        $partie = $this->lancer($salon);

        $this->assertSame('joueur', $partie->mode);
        $this->assertSame(10, $partie->taille_grille);
        $this->assertSame('placement', $partie->statut);
        $this->assertSame($salon->id, $partie->salon_id);
        $participants = $partie->participants()->orderBy('ordre_tour')->get();
        $this->assertSame([$this->hote->id, $this->invite->id], $participants->pluck('user_id')->all());
        $this->assertSame([1, 2], $participants->pluck('equipe')->all());
        $this->assertSame('en_partie', $salon->fresh()->statut);
        $this->assertSame('en_partie', $this->invite->fresh()->statut_presence);

        // Tout le monde est redirigé vers le placement
        Event::assertDispatched(PartieLancee::class, fn ($e) => $e->broadcastWith()['url'] === route('parties.placement', $partie));
        $this->actingAs($this->invite)->get("/parties/{$partie->id}/placement")->assertOk();
    }

    public function test_l_hote_peut_completer_avec_des_ia_en_equipe(): void
    {
        $salon = $this->salonPret([1 => [$this->hote], 2 => [$this->invite]], 2);

        $partie = $this->lancer($salon, avecIa: true);

        $this->assertSame('equipe', $partie->mode);
        $this->assertSame(4, $partie->participants()->count());
        $ias = $partie->participants()->where('est_ia', true)->get();
        $this->assertCount(2, $ias);
        // Les IA ont déjà placé leur flotte
        $this->assertTrue($ias->every(fn ($ia) => $ia->placement_valide && $ia->navires()->count() === 5));
    }

    public function test_inviter_un_joueur_par_son_pseudo(): void
    {
        $salon = $this->creerSalon();

        $this->postJson("/salons/{$salon->id}/inviter", ['pseudo' => 'Moussaillon'])->assertOk();
        Event::assertDispatched(InvitationSalon::class, fn ($e) => $e->invite->is($this->invite)
            && $e->broadcastOn()->name === "private-App.Models.User.{$this->invite->id}"
            && $e->broadcastWith()['code'] === $salon->code);

        $this->postJson("/salons/{$salon->id}/inviter", ['pseudo' => 'Inconnu'])->assertStatus(422);
    }

    public function test_un_non_membre_ne_voit_pas_le_salon(): void
    {
        $salon = $this->creerSalon();

        $this->actingAs($this->invite)->get("/salons/{$salon->id}")->assertRedirect('/salons');
        $this->getJson("/salons/{$salon->id}/etat")->assertForbidden();
    }
}
