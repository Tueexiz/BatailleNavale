<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AmisTest extends TestCase
{
    use RefreshDatabase;

    public function test_demande_puis_acceptation_puis_presence_dans_la_liste(): void
    {
        $alice = User::factory()->create(['pseudo' => 'Alice', 'niveau' => 1, 'xp' => 0]);
        $bob = User::factory()->create(['pseudo' => 'Bob', 'statut_presence' => 'en_ligne', 'niveau' => 4]);

        $this->actingAs($alice)->post(route('amis.demander'), ['pseudo' => 'Bob'])->assertSessionHas('succes');
        $this->assertDatabaseHas('amities', ['demandeur_id' => $alice->id, 'receveur_id' => $bob->id, 'statut' => 'en_attente']);
        $this->assertCount(0, $alice->amis()); // pas encore amis

        $this->actingAs($bob)->post(route('amis.accepter', $alice))->assertSessionHas('succes');
        $this->assertDatabaseHas('amities', ['demandeur_id' => $alice->id, 'receveur_id' => $bob->id, 'statut' => 'acceptee']);

        // Bob apparaît dans la liste d'Alice, avec son niveau et sa présence
        $this->actingAs($alice)->get(route('profil'))
            ->assertOk()->assertSee('Bob')->assertSee('en ligne · Niv. 4');
        // ... et Alice dans celle de Bob
        $this->assertSame(['Alice'], $bob->amis()->pluck('pseudo')->all());
    }

    public function test_on_ne_peut_pas_se_demander_soi_meme(): void
    {
        $alice = User::factory()->create(['pseudo' => 'Alice']);

        $this->actingAs($alice)->post(route('amis.demander'), ['pseudo' => 'Alice'])->assertSessionHas('erreur');

        $this->assertDatabaseCount('amities', 0);
    }

    public function test_pas_de_doublon(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create(['pseudo' => 'Bob']);

        $this->actingAs($alice)->post(route('amis.demander'), ['pseudo' => 'Bob']);
        $this->actingAs($alice)->post(route('amis.demander'), ['pseudo' => 'Bob'])->assertSessionHas('erreur');

        $this->assertDatabaseCount('amities', 1);
    }

    public function test_demande_croisee_acceptee_directement(): void
    {
        $alice = User::factory()->create(['pseudo' => 'Alice']);
        $bob = User::factory()->create(['pseudo' => 'Bob']);

        $this->actingAs($alice)->post(route('amis.demander'), ['pseudo' => 'Bob']);
        $this->actingAs($bob)->post(route('amis.demander'), ['pseudo' => 'Alice'])->assertSessionHas('succes');

        $this->assertDatabaseCount('amities', 1); // pas de 2e ligne
        $this->assertDatabaseHas('amities', ['demandeur_id' => $alice->id, 'receveur_id' => $bob->id, 'statut' => 'acceptee']);
    }

    public function test_refuser_annuler_et_retirer(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create(['pseudo' => 'Bob']);
        $carl = User::factory()->create(['pseudo' => 'Carl']);

        // Bob refuse
        $this->actingAs($alice)->post(route('amis.demander'), ['pseudo' => 'Bob']);
        $this->actingAs($bob)->post(route('amis.refuser', $alice));
        $this->assertDatabaseCount('amities', 0);

        // Alice annule sa demande à Carl
        $this->actingAs($alice)->post(route('amis.demander'), ['pseudo' => 'Carl']);
        $this->actingAs($alice)->post(route('amis.annuler', $carl));
        $this->assertDatabaseCount('amities', 0);

        // Carl accepte puis Alice le retire
        $this->actingAs($carl)->post(route('amis.demander'), ['pseudo' => $alice->pseudo]);
        $this->actingAs($alice)->post(route('amis.accepter', $carl));
        $this->actingAs($alice)->post(route('amis.retirer', $carl));
        $this->assertDatabaseCount('amities', 0);
    }

    public function test_on_ne_peut_pas_accepter_une_demande_inexistante(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();

        $this->actingAs($alice)->post(route('amis.accepter', $bob))->assertNotFound();
    }
}
