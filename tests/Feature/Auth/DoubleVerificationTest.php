<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\CodeConnexion;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Adresse confirmée, anti-robots et code de connexion par email. */
class DoubleVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function joueurProtege(): User
    {
        return tap(User::factory()->create(), fn ($j) => $j->forceFill(['double_verification' => true])->save());
    }

    /** Tape le bon mot de passe et renvoie le code parti par email. */
    private function demanderUnCode(User $joueur): string
    {
        Notification::fake();
        $this->post('/login', ['identifiant' => $joueur->pseudo, 'password' => 'password'])->assertRedirect(route('connexion.code'));

        return $this->dernierCode($joueur);
    }

    private function dernierCode(User $joueur): string
    {
        return Notification::sent($joueur, CodeConnexion::class)->last()->code;
    }

    public function test_un_inscrit_doit_confirmer_son_adresse_avant_de_jouer(): void
    {
        Notification::fake();
        $this->post('/register', ['pseudo' => 'Nouveau', 'email' => 'nouveau@example.com', 'password' => 'password', 'password_confirmation' => 'password']);
        $joueur = User::firstWhere('pseudo', 'Nouveau');

        Notification::assertSentTo($joueur, VerifyEmail::class);
        $this->get('/accueil')->assertRedirect(route('verification.notice'));
        $this->post('/parties/ia')->assertRedirect(route('verification.notice'));
        $this->get('/profile')->assertOk(); // pour corriger l'adresse

        $joueur->markEmailAsVerified();
        $this->actingAs($joueur->fresh())->get('/accueil')->assertOk();
    }

    public function test_un_robot_qui_remplit_le_champ_cache_est_refuse(): void
    {
        $this->post('/register', ['pseudo' => 'Robot', 'email' => 'robot@example.com', 'password' => 'password', 'password_confirmation' => 'password', 'info_sup' => 'http://spam'])
            ->assertSessionHasErrors('info_sup');
        $this->assertDatabaseMissing('users', ['pseudo' => 'Robot']);
    }

    public function test_les_inscriptions_a_la_chaine_sont_freinees(): void
    {
        foreach (range(1, 6) as $n) {
            $this->post('/register', []);
        }
        $this->post('/register', [])->assertStatus(429);
    }

    public function test_changer_d_adresse_envoie_un_nouveau_lien(): void
    {
        Notification::fake();
        $joueur = User::factory()->create(['pseudo' => 'Surcouf']);
        $this->actingAs($joueur)->patch('/profile', ['pseudo' => $joueur->pseudo, 'email' => 'autre@example.com']);
        Notification::assertSentTo($joueur, VerifyEmail::class);
    }

    public function test_sans_le_code_le_joueur_n_est_pas_connecte(): void
    {
        $joueur = $this->joueurProtege();
        $code = $this->demanderUnCode($joueur);

        $this->assertGuest();
        $this->get('/accueil')->assertRedirect(route('login'));
        $this->get('/connexion/code')->assertOk()->assertDontSee($code);

        $this->post('/connexion/code', ['code' => $code])->assertRedirect(route('accueil', absolute: false));
        $this->assertAuthenticatedAs($joueur);
        $this->assertNull(session('connexion'));
    }

    public function test_un_mauvais_mot_de_passe_n_envoie_pas_de_code(): void
    {
        Notification::fake();
        $this->post('/login', ['identifiant' => $this->joueurProtege()->pseudo, 'password' => 'faux'])->assertSessionHasErrors('identifiant');
        Notification::assertNothingSent();
        $this->get('/connexion/code')->assertRedirect(route('login'));
    }

    public function test_cinq_mauvais_codes_annulent_la_connexion(): void
    {
        $code = $this->demanderUnCode($this->joueurProtege());
        $faux = $code === '000000' ? '111111' : '000000';
        foreach (range(1, 5) as $n) {
            $this->post('/connexion/code', ['code' => $faux])->assertSessionHasErrors('code');
        }
        $this->post('/connexion/code', ['code' => $code])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_le_code_expire(): void
    {
        $code = $this->demanderUnCode($this->joueurProtege());
        $this->travel(11)->minutes();
        $this->post('/connexion/code', ['code' => $code])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_un_nouveau_code_remplace_l_ancien_et_les_envois_sont_limites(): void
    {
        $joueur = $this->joueurProtege();
        $ancien = $this->demanderUnCode($joueur);
        $this->post('/connexion/code/renvoyer')->assertSessionHas('status');
        $nouveau = $this->dernierCode($joueur);
        if ($ancien !== $nouveau) {
            $this->post('/connexion/code', ['code' => $ancien])->assertSessionHasErrors('code');
        }
        foreach (range(1, 3) as $n) {
            $this->post('/connexion/code/renvoyer');
        }
        $this->post('/connexion/code/renvoyer')->assertSessionHasErrors('code');
        Notification::assertSentToTimes($joueur, CodeConnexion::class, 5);
    }

    public function test_activer_et_couper_demande_le_mot_de_passe(): void
    {
        $joueur = User::factory()->create();
        $this->actingAs($joueur)->put('/profile/double-verification', ['activer' => 1, 'password' => 'faux'])
            ->assertSessionHasErrorsIn('doubleVerification', 'password');
        $this->assertFalse($joueur->fresh()->double_verification);

        $this->put('/profile/double-verification', ['activer' => 1, 'password' => 'password']);
        $this->assertTrue($joueur->fresh()->double_verification);
        $this->put('/profile/double-verification', ['activer' => 0, 'password' => 'password']);
        $this->assertFalse($joueur->fresh()->double_verification);
    }

    public function test_les_emails_portent_l_habillage_du_jeu(): void
    {
        $joueur = User::factory()->create(['pseudo' => 'Surcouf']);
        foreach ([[new VerifyEmail, 'verify-email/'], [new ResetPassword('jeton'), 'reset-password/jeton'], [new CodeConnexion('012345', 10), '012345']] as [$email, $attendu]) {
            $html = (string) $email->toMail($joueur)->render();
            $this->assertStringContainsString('images/email.jpg', $html);
            $this->assertStringContainsString('Surcouf', $html);
            $this->assertStringContainsString($attendu, $html);
        }
    }

    public function test_un_serveur_d_emails_muet_ne_fait_pas_planter_le_site(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);
        $this->actingAs(User::factory()->unverified()->create())
            ->post('/email/verification-notification')->assertSessionHasErrors('email');
    }
}
