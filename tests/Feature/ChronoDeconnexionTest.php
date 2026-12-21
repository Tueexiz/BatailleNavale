<?php

namespace Tests\Feature;

use App\Events\PartieDemarree;
use App\Events\PartieTerminee;
use App\Events\PlacementValide;
use App\Events\SalonMisAJour;
use App\Events\TirEffectue;
use App\Events\TourPasse;
use App\Jeu\MoteurDeJeu;
use App\Jeu\Placement;
use App\Models\Partie;
use App\Models\Salon;
use App\Models\TypeBateau;
use App\Models\User;
use Database\Seeders\CatalogueSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Chrono de tour, déconnexion (heartbeat, forfait) et brouillage radar contre un humain.
 * Le temps est GELÉ (freezeSecond) puis avancé avec $this->travel(...) : pas d'attente réelle.
 */
class ChronoDeconnexionTest extends TestCase
{
    use OutilsMultijoueur, RefreshDatabase;

    private User $amiral;

    private User $moussaillon;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->seed(CatalogueSeeder::class);
        $this->amiral = User::factory()->create(['pseudo' => 'Amiral', 'niveau' => 1, 'xp' => 0]);
        $this->moussaillon = User::factory()->create(['pseudo' => 'Moussaillon', 'niveau' => 1, 'xp' => 0]);
        Event::fake([PlacementValide::class, PartieDemarree::class, TirEffectue::class, PartieTerminee::class, TourPasse::class, SalonMisAJour::class]);
    }

    /** 1v1 en ligne, flottes placées. L'Amiral (équipe 1) joue en premier. */
    private function partie1v1(): Partie
    {
        $partie = $this->lancer($this->salonPret([1 => [$this->amiral], 2 => [$this->moussaillon]], 1));
        $this->placer($partie, $this->amiral)->assertOk();
        $this->placer($partie, $this->moussaillon)->assertOk();

        return $partie->fresh();
    }

    private function tirer(Partie $partie, User $joueur, int $x, int $y)
    {
        return $this->actingAs($joueur)->postJson("/parties/{$partie->id}/tirs", ['x' => $x, 'y' => $y])->assertOk();
    }

    private function joueurActif(Partie $partie): User
    {
        return (new MoteurDeJeu($partie->fresh()))->participantActif()->user;
    }

    /* =====================================================================
     * 1. CHRONO
     * ===================================================================== */

    public function test_le_chrono_demarre_au_premier_tour_et_repart_a_chaque_tour(): void
    {
        $partie = $this->partie1v1();
        $this->assertEquals(now()->addSeconds(30), $partie->fin_tour_at);

        // L'état envoyé au navigateur contient l'échéance ET l'heure du serveur
        $etat = $this->actingAs($this->amiral)->getJson("/parties/{$partie->id}/etat")->json('partie');
        $this->assertSame(now()->addSeconds(30)->getTimestampMs(), $etat['finTourAt']);
        $this->assertSame(now()->getTimestampMs(), $etat['maintenant']);
        $this->assertSame(30, $etat['dureeTour']);

        // 12 s plus tard, l'Amiral tire : le Moussaillon a de nouveau 30 s pleines
        $this->travel(12)->seconds();
        $this->tirer($partie, $this->amiral, 9, 9);
        $this->assertEquals(now()->addSeconds(30), $partie->fresh()->fin_tour_at);
        Event::assertDispatched(TirEffectue::class, fn ($e) => $e->broadcastWith()['finTourAt'] === now()->addSeconds(30)->getTimestampMs());
    }

    public function test_temps_ecoule_trop_tot_est_refuse_et_ne_change_rien(): void
    {
        $partie = $this->partie1v1();
        $this->travel(29)->seconds();

        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/temps-ecoule")
            ->assertStatus(422)->assertJsonValidationErrors('chrono');

        $this->assertSame(1, $partie->fresh()->numero_tour);
        $this->assertSame(0, $this->participantDe($partie, $this->amiral)->tours_manques);
        Event::assertNotDispatched(TourPasse::class);
    }

    /** Les IA jouent juste après le tour manqué : l'échéance dépassée ne doit pas les bloquer. */
    public function test_temps_ecoule_tres_en_retard_laisse_jouer_les_ia(): void
    {
        $salon = Salon::creerPar($this->amiral, 2);
        $salon->membres()->syncWithoutDetaching([$this->amiral->id => ['equipe' => 1, 'est_pret' => true]]);
        $partie = MoteurDeJeu::creerPartieDepuisSalon($salon);
        // L'IA alliée s'est placée au hasard : l'Amiral se place sur les cases qu'elle a laissées libres
        $moteur = new MoteurDeJeu($partie->fresh());
        $moi = $this->participantDe($partie, $this->amiral);
        $moteur->validerPlacement(
            $moi,
            Placement::flotteAleatoire(TypeBateau::orderBy('id')->get(), $partie->taille_grille, $moteur->casesDesNaviresDeLEquipe($moi->equipe)),
            Placement::caissesAleatoires($partie->taille_grille, $moteur->caissesDeLEquipe($moi->equipe)),
        );

        $this->travel(5)->minutes(); // page restée en veille : bien plus que la marge du chrono
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/temps-ecoule")->assertOk()
            ->assertJsonPath('evenements.0.type', 'tour_passe');

        $this->assertSame('Amiral', $this->joueurActif($partie)->pseudo); // les 3 IA ont joué
        $this->assertEquals(now()->addSeconds(30), $partie->fresh()->fin_tour_at);
    }

    public function test_temps_ecoule_passe_le_tour_et_compte_un_tour_manque(): void
    {
        $partie = $this->partie1v1();
        // L'Amiral avait une série de 2 en cours
        $this->participantDe($partie, $this->amiral)->update(['serie_en_cours' => 2]);

        $this->travel(31)->seconds();
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/temps-ecoule")->assertOk()
            ->assertJsonPath('evenements.0.type', 'tour_passe')
            ->assertJsonPath('evenements.0.tireur', 'Amiral')
            ->assertJsonPath('etat.partie.monTour', true);

        $amiral = $this->participantDe($partie, $this->amiral);
        $this->assertSame(1, $amiral->tours_manques);
        $this->assertSame(0, $amiral->serie_en_cours); // ne pas jouer casse la série
        $this->assertSame(2, $partie->fresh()->numero_tour);
        $this->assertTrue($this->joueurActif($partie)->is($this->moussaillon));
        $this->assertEquals(now()->addSeconds(30), $partie->fresh()->fin_tour_at); // nouveau chrono
        Event::assertDispatched(TourPasse::class, fn ($e) => $e->broadcastWith()['evenements'][0]['tireur'] === 'Amiral');
    }

    public function test_un_double_appel_ne_passe_qu_un_seul_tour(): void
    {
        $partie = $this->partie1v1();
        $this->travel(31)->seconds();

        // Les deux navigateurs voient le chrono à 0 et appellent en même temps
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/temps-ecoule")->assertOk();
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/temps-ecoule")->assertStatus(422);

        $this->assertSame(2, $partie->fresh()->numero_tour);
        $this->assertSame(1, $this->participantDe($partie, $this->amiral)->tours_manques);
        $this->assertSame(0, $this->participantDe($partie, $this->moussaillon)->tours_manques);
        Event::assertDispatchedTimes(TourPasse::class, 1);
    }

    public function test_la_serie_pression_reduit_le_chrono_de_l_adversaire(): void
    {
        $partie = $this->partie1v1();
        // L'Amiral a déjà 8 touches d'affilée : la 9e déclenche « Pression »
        $this->participantDe($partie, $this->amiral)->update(['serie_en_cours' => 8]);

        $this->tirer($partie, $this->amiral, 0, 0)->assertJsonPath('evenements.1.nom', 'Pression');

        // Le Moussaillon n'a plus que 10 s, pendant 3 tours
        $this->assertEquals(now()->addSeconds(10), $partie->fresh()->fin_tour_at);
        $etat = $this->actingAs($this->moussaillon)->getJson("/parties/{$partie->id}/etat")->json();
        $this->assertSame(10, $etat['partie']['dureeTour']);
        $this->assertSame(2, $etat['moi']['chronoReduit']); // encore 2 tours réduits ensuite

        // L'Amiral, lui, garde 30 s
        $this->tirer($partie, $this->moussaillon, 9, 9);
        $this->assertEquals(now()->addSeconds(30), $partie->fresh()->fin_tour_at);
        $this->tirer($partie, $this->amiral, 9, 9);
        $this->assertEquals(now()->addSeconds(10), $partie->fresh()->fin_tour_at);
    }

    public function test_un_tir_apres_l_echeance_est_refuse(): void
    {
        $partie = $this->partie1v1();
        $this->travel(30 + MoteurDeJeu::MARGE_CHRONO + 1)->seconds();

        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/tirs", ['x' => 0, 'y' => 0])
            ->assertStatus(422)->assertJsonPath('errors.tir.0', 'Temps écoulé : ton tour est passé.');
        $this->assertSame(0, $this->participantDe($partie, $this->amiral)->nb_tirs);
    }

    public function test_pas_de_chrono_contre_l_ia(): void
    {
        $this->actingAs($this->amiral)->post('/parties/ia');
        $partie = Partie::latest('id')->first();
        $this->placer($partie, $this->amiral)->assertOk();

        $this->assertNull($partie->fresh()->fin_tour_at);
        $this->assertNull($this->getJson("/parties/{$partie->id}/etat")->json('partie.finTourAt'));

        $this->travel(5)->minutes();
        $this->postJson("/parties/{$partie->id}/temps-ecoule")->assertStatus(422);
        $this->assertSame(1, $partie->fresh()->numero_tour);
    }

    public function test_la_commande_passe_les_tours_expires(): void
    {
        $partie = $this->partie1v1();

        $this->artisan('parties:verifier-chronos')->assertSuccessful();
        $this->assertSame(1, $partie->fresh()->numero_tour); // pas encore expiré

        $this->travel(31)->seconds();
        $this->artisan('parties:verifier-chronos')->assertSuccessful();
        $this->assertSame(2, $partie->fresh()->numero_tour);
        Event::assertDispatched(TourPasse::class);
    }

    /* =====================================================================
     * 2. DÉCONNEXION
     * ===================================================================== */

    public function test_le_heartbeat_remet_les_tours_manques_a_zero(): void
    {
        $partie = $this->partie1v1();
        $moussaillon = $this->participantDe($partie, $this->moussaillon);
        $moussaillon->update(['tours_manques' => 3]);

        // Onglet ouvert mais personne devant (pas de souris ni de clavier) : le compteur reste
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/presence", ['actif' => false])->assertOk();
        $this->assertSame(3, $moussaillon->fresh()->tours_manques);
        $this->assertTrue($moussaillon->fresh()->estDeconnecte());

        // Le joueur revient : compteur à 0, il reprend normalement
        $this->travel(10)->seconds();
        $this->postJson("/parties/{$partie->id}/presence", ['actif' => true])->assertOk()
            ->assertJsonPath('participants.1.deconnecte', false);
        $this->assertSame(0, $moussaillon->fresh()->tours_manques);
        $this->assertEquals(now(), $moussaillon->fresh()->derniere_activite_at);
        $this->assertEquals(now(), $this->moussaillon->fresh()->derniere_activite_at);
    }

    public function test_le_forfait_est_refuse_si_l_adversaire_est_actif(): void
    {
        $partie = $this->partie1v1();
        $this->travel(40)->seconds();
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/presence")->assertOk();

        $this->travel(30)->seconds(); // 30 s sans heartbeat : pas encore 60
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/forfait")
            ->assertStatus(422)->assertJsonValidationErrors('forfait');

        $this->assertSame('en_cours', $partie->fresh()->statut);
        Event::assertNotDispatched(PartieTerminee::class);
    }

    public function test_le_forfait_est_accepte_apres_3_tours_manques(): void
    {
        $partie = $this->partie1v1();
        $monnaieAvant = $this->amiral->fresh()->monnaie;

        // Le Moussaillon garde l'onglet ouvert (heartbeat) mais ne joue plus : 3 tours passent
        for ($i = 0; $i < 3; $i++) {
            $this->tirer($partie, $this->amiral, 9, $i);
            $this->travel(31)->seconds();
            $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/presence", ['actif' => false]);
            $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/temps-ecoule")->assertOk();
        }
        $this->assertSame(3, $this->participantDe($partie, $this->moussaillon)->tours_manques);

        // L'Amiral voit que le forfait est possible, et le réclame
        $this->actingAs($this->amiral)->getJson("/parties/{$partie->id}/etat")->assertJsonPath('forfait.possible', true);
        $this->postJson("/parties/{$partie->id}/forfait")->assertOk()->assertJsonPath('url', route('parties.fin', $partie));

        $partie->refresh();
        $this->assertSame('terminee', $partie->statut);
        $this->assertSame(1, $partie->equipe_gagnante);
        $this->assertNull($partie->fin_tour_at);
        // Récompenses normales de victoire, plus la prime du niveau 2 (100 pièces)
        $this->assertSame($monnaieAvant + MoteurDeJeu::VICTOIRE['monnaie'] + User::primeDeNiveaux(1, 1), $this->amiral->fresh()->monnaie);
        Event::assertDispatched(PartieTerminee::class, fn ($e) => $e->broadcastWith()['raison'] === 'forfait');

        $this->get("/parties/{$partie->id}/fin")->assertOk()->assertSee('Victoire par forfait');
        $this->actingAs($this->moussaillon)->get("/parties/{$partie->id}/fin")->assertOk()->assertSee('Défaite par forfait');
    }

    public function test_le_forfait_est_accepte_apres_60_s_sans_heartbeat(): void
    {
        $partie = $this->partie1v1();

        // Le Moussaillon ferme son onglet : plus aucun signe de vie
        $this->travel(61)->seconds();
        $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/presence")->assertOk()
            ->assertJsonPath('participants.1.deconnecte', true)
            ->assertJsonPath('forfait.possible', true);

        $this->postJson("/parties/{$partie->id}/forfait")->assertOk();
        $this->assertSame(1, $partie->fresh()->equipe_gagnante);
        $this->assertSame(MoteurDeJeu::VICTOIRE['xp'], $this->participantDe($partie, $this->amiral)->xp_gagne);
    }

    public function test_le_compte_a_rebours_du_forfait_part_du_dernier_signe_de_vie(): void
    {
        $partie = $this->partie1v1();
        $this->travel(20)->seconds();
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/presence");

        $forfait = $this->actingAs($this->amiral)->postJson("/parties/{$partie->id}/presence")->json('forfait');
        $this->assertFalse($forfait['possible']);
        $this->assertSame(now()->addSeconds(60)->getTimestampMs(), $forfait['possibleA']);
    }

    public function test_en_equipe_le_tour_d_un_joueur_deconnecte_passe_au_chrono(): void
    {
        $a2 = User::factory()->create(['pseudo' => 'A2']);
        $b2 = User::factory()->create(['pseudo' => 'B2']);
        $partie = $this->lancer($this->salonPret([1 => [$this->amiral, $a2], 2 => [$this->moussaillon, $b2]], 2));
        $this->placer($partie, $this->amiral, 0)->assertOk();
        $this->placer($partie, $a2, 6)->assertOk();
        $this->placer($partie, $this->moussaillon, 0)->assertOk();
        $this->placer($partie, $b2, 6)->assertOk();

        // L'Amiral (1er à jouer) est parti : au bout de 30 s, un adversaire fait passer son tour
        $this->travel(31)->seconds();
        $this->actingAs($b2)->postJson("/parties/{$partie->id}/temps-ecoule")->assertOk();
        $this->assertTrue($this->joueurActif($partie)->is($this->moussaillon));

        // Une équipe pas entièrement déconnectée : pas de forfait possible
        $this->travel(40)->seconds(); // l'Amiral est muet depuis 71 s ; A2 donne signe de vie
        $this->actingAs($a2)->postJson("/parties/{$partie->id}/presence");
        $this->actingAs($this->moussaillon)->postJson("/parties/{$partie->id}/presence");
        $this->postJson("/parties/{$partie->id}/forfait")->assertStatus(422);

        // Toute l'équipe 1 est muette depuis plus de 60 s : l'équipe 2 peut réclamer la victoire
        $this->travel(61)->seconds();
        $this->actingAs($b2)->postJson("/parties/{$partie->id}/forfait")->assertOk();
        $this->assertSame(2, $partie->fresh()->equipe_gagnante);
    }

    public function test_le_canal_de_presence_de_la_partie_donne_le_participant(): void
    {
        $partie = $this->partie1v1();
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'cle-de-test',
            'broadcasting.connections.reverb.secret' => 'secret-de-test',
            'broadcasting.connections.reverb.app_id' => '1',
        ]);
        require base_path('routes/channels.php');

        $demande = ['socket_id' => '1234.5678', 'channel_name' => "presence-partie.{$partie->id}"];
        $reponse = $this->actingAs($this->moussaillon)->post('/broadcasting/auth', $demande)->assertOk();
        $this->assertSame($this->participantDe($partie, $this->moussaillon)->id, json_decode($reponse->json('channel_data'), true)['user_info']['participantId']);
        $this->actingAs(User::factory()->create())->post('/broadcasting/auth', $demande)->assertForbidden();
    }

    /* =====================================================================
     * 3. PRÉSENCE SUR LE SITE (amis, salon)
     * ===================================================================== */

    public function test_la_deconnexion_passe_hors_ligne(): void
    {
        $this->actingAs($this->amiral)->get('/accueil');
        $this->assertSame('en_ligne', $this->amiral->fresh()->presence);

        $this->post('/logout')->assertRedirect('/');
        $this->assertSame('hors_ligne', $this->amiral->fresh()->statut_presence);
        $this->assertSame('hors_ligne', $this->amiral->fresh()->presence);
    }

    public function test_un_ami_inactif_depuis_2_minutes_apparait_hors_ligne(): void
    {
        $this->amiral->demandesEnvoyees()->attach($this->moussaillon->id, ['statut' => 'acceptee']);
        $this->actingAs($this->moussaillon)->postJson('/presence')->assertOk();

        $this->actingAs($this->amiral)->get('/profil')->assertSee('en ligne · Niv. 1');

        $this->travel(3)->minutes(); // le Moussaillon a fermé son onglet sans se déconnecter
        $this->actingAs($this->amiral)->get('/profil')->assertSee('hors ligne · Niv. 1');
    }

    public function test_un_membre_inactif_est_retire_du_salon_avec_transfert_d_hote(): void
    {
        $salon = Salon::creerPar($this->amiral, 1);
        $this->actingAs($this->moussaillon)->post("/salons/{$salon->id}/rejoindre");

        // L'hôte ne donne plus signe de vie ; le Moussaillon, lui, a la page du salon ouverte
        $this->travel(61)->seconds();
        $this->actingAs($this->moussaillon)->getJson("/salons/{$salon->id}/etat")->assertOk()
            ->assertJsonCount(1, 'membres')
            ->assertJsonPath('hoteId', $this->moussaillon->id);

        $this->assertFalse($salon->fresh()->aPourMembre($this->amiral));
        Event::assertDispatched(SalonMisAJour::class, fn ($e) => $e->salon->is($salon));
    }

    /* =====================================================================
     * 4. BROUILLAGE RADAR CONTRE UN HUMAIN
     * ===================================================================== */

    public function test_le_brouillage_masque_les_resultats_puis_les_revele(): void
    {
        $partie = $this->partie1v1();
        // L'Amiral a 4 touches d'affilée : la 5e déclenche « Brouillage radar » sur le Moussaillon
        $this->participantDe($partie, $this->amiral)->update(['serie_en_cours' => 4]);
        $this->tirer($partie, $this->amiral, 0, 0)->assertJsonPath('evenements.1.nom', 'Brouillage radar');

        // Le Moussaillon touche le porte-avions de l'Amiral en (0, 0)... mais ne le sait pas
        $reponse = $this->tirer($partie, $this->moussaillon, 0, 0);
        $this->assertSame('brouille', $reponse->json('evenements.0.resultat'));
        $this->assertSame([['x' => 0, 'y' => 0, 'resultat' => 'brouille']], $reponse->json('etat.grilleEnnemie.tirs'));
        $this->assertNull($reponse->json('etat.moi.serie')); // sa série trahirait la touche
        $this->assertNull($reponse->json('etat.moi.touches'));
        $this->assertSame(1, $reponse->json('etat.moi.brouillage')); // encore 1 tir brouillé

        // Même en lisant le JSON de l'état, rien ne filtre ; l'Amiral, lui, voit la vraie touche
        $this->assertStringNotContainsString('touche', json_encode($this->actingAs($this->moussaillon)->getJson("/parties/{$partie->id}/etat")->json('grilleEnnemie')));
        $this->assertSame('touche', $this->actingAs($this->amiral)->getJson("/parties/{$partie->id}/etat")->json('grilleAlliee.tirs.0.resultat'));
        Event::assertDispatched(TirEffectue::class, fn ($e) => $e->tireur?->user_id === $this->moussaillon->id
            && $e->broadcastWith()['evenements'][0]['resultat'] === 'touche');

        // 2e tir brouillé (dans l'eau), puis l'Amiral joue
        $this->tirer($partie, $this->amiral, 9, 9);
        $this->tirer($partie, $this->moussaillon, 9, 9)->assertJsonPath('evenements.0.resultat', 'brouille');
        $this->tirer($partie, $this->amiral, 9, 8);

        // Nouveau tour du Moussaillon : le brouillage est fini, les résultats sont révélés
        $etat = $this->actingAs($this->moussaillon)->getJson("/parties/{$partie->id}/etat")->json();
        $this->assertSame([['x' => 0, 'y' => 0, 'resultat' => 'touche'], ['x' => 9, 'y' => 9, 'resultat' => 'rate']], $etat['grilleEnnemie']['tirs']);
        $this->assertFalse($etat['moi']['brouille']);
        $this->assertSame(0, $etat['moi']['serie']); // le tir dans l'eau a cassé la série
        $this->assertSame(1, $etat['moi']['touches']);
    }

    /** Le Moussaillon subit un brouillage radar (2 tirs) et a déjà une série de $serie touches. */
    private function moussaillonBrouille(Partie $partie, int $serie): void
    {
        $moussaillon = $this->participantDe($partie, $this->moussaillon);
        $moussaillon->definirEffet('brouillage', 2);
        $moussaillon->serie_en_cours = $serie;
        $moussaillon->save();
    }

    public function test_le_brouillage_masque_aussi_les_tirs_bonus_et_le_tresor(): void
    {
        $partie = $this->partie1v1();
        $this->moussaillonBrouille($partie, 6);
        $this->tirer($partie, $this->amiral, 9, 9);

        // 7e touche d'affilée : « Barrage » (3 tirs bonus)... que le Moussaillon ne doit pas deviner
        $reponse = $this->tirer($partie, $this->moussaillon, 0, 0);
        $this->assertSame(3, $this->participantDe($partie, $this->moussaillon)->effet('tirs_bonus') + 1); // 1 déjà consommé
        $this->assertNull(collect($reponse->json('evenements'))->firstWhere('type', 'serie'));
        $this->assertNull($reponse->json('etat.moi.tirsBonus'));
        $bonus = collect($reponse->json('evenements'))->firstWhere('type', 'tir_bonus');
        $this->assertNull($bonus['restants']);

        // Le haut de la page cache aussi le trésor et le niveau
        $this->actingAs($this->moussaillon)->get("/parties/{$partie->id}")->assertOk()
            ->assertSee('niveau ?');
        // Sans brouillage, l'Amiral voit les siens
        $this->actingAs($this->amiral)->get("/parties/{$partie->id}")->assertOk()
            ->assertDontSee('niveau ?');
    }

    public function test_les_cases_revelees_pendant_le_brouillage_sont_cachees_jusqu_a_la_fin(): void
    {
        $partie = $this->partie1v1();
        $this->moussaillonBrouille($partie, 2);
        $this->tirer($partie, $this->amiral, 9, 9);

        // 3e touche d'affilée : « Éclaireurs » révèle une zone 3×3... cachée au tireur brouillé
        $reponse = $this->tirer($partie, $this->moussaillon, 0, 0);
        $this->assertNull(collect($reponse->json('evenements'))->firstWhere('type', 'serie'));
        $this->assertSame([], $reponse->json('etat.grilleEnnemie.revelees'));
        $this->assertNotEmpty($this->participantDe($partie, $this->moussaillon)->effet('revelees'));

        // 2e tir brouillé, puis le brouillage se termine au tour suivant : la zone apparaît
        $this->tirer($partie, $this->amiral, 9, 8);
        $this->tirer($partie, $this->moussaillon, 9, 9);
        $this->tirer($partie, $this->amiral, 9, 7);
        $revelees = $this->actingAs($this->moussaillon)->getJson("/parties/{$partie->id}/etat")->json('grilleEnnemie.revelees');
        $this->assertNotEmpty($revelees);
        $this->assertArrayNotHasKey('brouille', $revelees[0]);
    }
}
