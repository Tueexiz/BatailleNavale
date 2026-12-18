<?php

namespace Tests\Feature;

use App\Models\Partie;
use App\Models\Salon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** php artisan migrate:fresh --seed doit donner une base de démonstration complète. */
class DemoSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_base_de_demo_est_complete(): void
    {
        $this->seed(); // DatabaseSeeder

        $this->assertSame(['Amiral', 'Corsaire', 'Moussaillon', 'Sirène', 'Vigie'], User::orderBy('pseudo')->pluck('pseudo')->all());
        $this->assertGreaterThanOrEqual(5, Partie::where('statut', 'terminee')->count());
        $this->assertSame(1, Salon::where('statut', 'ouvert')->where('est_prive', false)->count());

        // Mot de passe « password » pour tous
        $this->post('/login', ['identifiant' => 'Amiral', 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticated();

        // Le profil de l'Amiral n'est pas vide : historique, amis, demande reçue
        $amiral = User::where('pseudo', 'Amiral')->first();
        $this->actingAs($amiral)->get('/profil')->assertOk()
            ->assertViewHas('stats', fn ($s) => $s['parties'] >= 4)
            ->assertViewHas('amis', fn ($amis) => $amis->pluck('pseudo')->sort()->values()->all() === ['Corsaire', 'Moussaillon'])
            ->assertViewHas('demandesRecues', fn ($d) => $d->pluck('pseudo')->all() === ['Vigie']);
        $this->actingAs($amiral)->get('/salons')->assertOk()->assertSee('Corsaire');
    }
}
