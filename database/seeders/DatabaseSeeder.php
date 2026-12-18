<?php

namespace Database\Seeders;

use App\Jeu\MoteurDeJeu;
use App\Jeu\Placement;
use App\Models\Arme;
use App\Models\ExemplaireArme;
use App\Models\Participant;
use App\Models\Partie;
use App\Models\Salon;
use App\Models\TypeBateau;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * BASE DE DÉMONSTRATION : php artisan migrate:fresh --seed
 *
 *  - le catalogue (bateaux, armes, séries) ;
 *  - 5 joueurs, mot de passe « password » pour tous ;
 *  - des amitiés acceptées et des demandes en attente ;
 *  - quelques parties TERMINÉES, jouées pour de vrai par le moteur de jeu
 *    (profil, statistiques et historique ne sont pas vides) ;
 *  - un salon public ouvert, prêt à être rejoint.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogueSeeder::class);

        // ---------- Les joueurs (mot de passe : "password") ----------
        $amiral = User::factory()->create(['pseudo' => 'Amiral', 'email' => 'amiral@test.fr', 'niveau' => 5, 'monnaie' => 3000]);
        $moussaillon = User::factory()->create(['pseudo' => 'Moussaillon', 'email' => 'moussaillon@test.fr']);
        $corsaire = User::factory()->create(['pseudo' => 'Corsaire', 'email' => 'corsaire@test.fr', 'niveau' => 3, 'monnaie' => 1200]);
        $vigie = User::factory()->create(['pseudo' => 'Vigie', 'email' => 'vigie@test.fr', 'niveau' => 2]);
        $sirene = User::factory()->create(['pseudo' => 'Sirène', 'email' => 'sirene@test.fr']);

        // L'Amiral a déjà 3 armes équipées, pour tester les armes spéciales en partie
        foreach (['Salve en croix' => 'Porte-avions', 'Sonar' => 'Torpilleur', 'Bordée' => 'Cuirassé'] as $arme => $bateau) {
            ExemplaireArme::create([
                'user_id' => $amiral->id,
                'arme_id' => Arme::where('nom', $arme)->value('id'),
                'type_bateau_equipe_id' => TypeBateau::where('nom', $bateau)->value('id'),
            ]);
        }
        // ... et une arme en réserve dans l'inventaire du Corsaire
        ExemplaireArme::create(['user_id' => $corsaire->id, 'arme_id' => Arme::where('nom', 'Salve en croix')->value('id')]);

        // ---------- Amitiés (table amities : demandeur → receveur) ----------
        $amiral->demandesEnvoyees()->attach($moussaillon->id, ['statut' => 'acceptee']);
        $corsaire->demandesEnvoyees()->attach($amiral->id, ['statut' => 'acceptee']);
        $moussaillon->demandesEnvoyees()->attach($corsaire->id, ['statut' => 'acceptee']);
        $vigie->demandesEnvoyees()->attach($amiral->id, ['statut' => 'en_attente']);   // reçue par l'Amiral
        $amiral->demandesEnvoyees()->attach($sirene->id, ['statut' => 'en_attente']);  // envoyée par l'Amiral

        // ---------- Parties terminées (dans le passé) ----------
        // Contre l'IA : l'Amiral gagne deux fois, perd une fois
        $this->aLaDate(5, fn () => $this->partieContreIA($amiral, 0.6));
        $this->aLaDate(4, fn () => $this->partieContreIA($amiral, 0.05));
        $this->aLaDate(2, fn () => $this->partieContreIA($amiral, 0.7));
        $this->aLaDate(3, fn () => $this->partieContreIA($moussaillon, 0.5));

        // En ligne, 1v1 : l'Amiral contre le Moussaillon, puis le Corsaire contre la Vigie
        $this->aLaDate(3, fn () => $this->partieEnLigne([1 => [$amiral], 2 => [$moussaillon]], [$amiral->id => 0.5, $moussaillon->id => 0.3]));
        $this->aLaDate(1, fn () => $this->partieEnLigne([1 => [$corsaire], 2 => [$vigie]], [$corsaire->id => 0.4, $vigie->id => 0.4]));

        // En équipe, 2v2 : Amiral + Corsaire contre Moussaillon + Sirène
        $this->aLaDate(1, fn () => $this->partieEnLigne(
            [1 => [$amiral, $corsaire], 2 => [$moussaillon, $sirene]],
            [$amiral->id => 0.5, $corsaire->id => 0.4, $moussaillon->id => 0.3, $sirene->id => 0.3],
        ));

        // ---------- Un salon public ouvert (2v2), à rejoindre depuis « Multijoueur » ----------
        $salon = Salon::creerPar($corsaire, 2);
        $salon->ajouterMembre($sirene);
        $salon->membres()->updateExistingPivot($sirene->id, ['est_pret' => true]);
        // Les autres sont déconnectés ; le Corsaire et la Sirène « viennent de passer » dans leur salon
        User::whereNotIn('id', [$corsaire->id, $sirene->id])->update(['statut_presence' => 'hors_ligne']);
        User::whereIn('id', [$corsaire->id, $sirene->id])->update(['derniere_activite_at' => now()]);
    }

    /** Joue $partie « il y a $jours jours » (les dates de début et de fin sont dans le passé). */
    private function aLaDate(int $jours, callable $jouer): void
    {
        Carbon::setTestNow(now()->subDays($jours)->setTime(rand(14, 21), rand(0, 59)));
        $jouer();
        Carbon::setTestNow();
    }

    /** Une partie contre l'IA, jouée jusqu'au bout. $adresse : probabilité de viser juste (0 à 1). */
    private function partieContreIA(User $joueur, float $adresse): void
    {
        $partie = MoteurDeJeu::creerPartieContreIA($joueur);
        $this->placerAuHasard($partie);
        $this->jouerJusquALaFin($partie, [$joueur->id => $adresse]);
    }

    /** Une partie en ligne lancée depuis un salon, jouée jusqu'au bout, puis tout le monde quitte le salon. */
    private function partieEnLigne(array $equipes, array $adresses): void
    {
        $salon = Salon::creerPar($equipes[1][0], count($equipes[1]));
        foreach ($equipes as $equipe => $joueurs) {
            foreach ($joueurs as $joueur) {
                $salon->membres()->syncWithoutDetaching([$joueur->id => ['equipe' => $equipe, 'est_pret' => true]]);
            }
        }

        $partie = MoteurDeJeu::creerPartieDepuisSalon($salon);
        $this->placerAuHasard($partie);
        $this->jouerJusquALaFin($partie, $adresses);

        foreach ($salon->membres as $membre) {
            $salon->retirerMembre($membre); // le dernier parti ferme le salon
        }
    }

    /** Chaque humain place sa flotte et ses caisses au hasard (comme le placement automatique). */
    private function placerAuHasard(Partie $partie): void
    {
        $moteur = new MoteurDeJeu($partie);
        foreach ($partie->participants()->where('placement_valide', false)->get() as $participant) {
            $moteur->validerPlacement(
                $participant,
                Placement::flotteAleatoire(TypeBateau::orderBy('id')->get(), $partie->taille_grille, $moteur->casesDesNaviresDeLEquipe($participant->equipe)),
                Placement::caissesAleatoires($partie->taille_grille, $moteur->caissesDeLEquipe($participant->equipe)),
            );
        }
    }

    /**
     * Les humains tirent à tour de rôle (les IA jouent toutes seules dans jouerTour)
     * jusqu'à ce qu'une flotte soit coulée. Un joueur « adroit » vise plus souvent un navire.
     */
    private function jouerJusquALaFin(Partie $partie, array $adresses): void
    {
        while ($partie->refresh()->statut === 'en_cours') {
            $moteur = new MoteurDeJeu($partie);
            $actif = $moteur->participantActif();
            [$x, $y] = $this->choisirCase($moteur, $actif, $adresses[$actif->user_id] ?? 0.3);
            $moteur->jouerTour($actif, $x, $y);
            // Le temps de réfléchir (durée réaliste). Toujours moins de 10 s : sous « Pression »,
            // le chrono du tour tombe à 10 s et un tir plus tardif serait refusé par le moteur.
            Carbon::setTestNow(now()->addSeconds(rand(3, 9)));
        }
    }

    /** Une case pas encore visée : sur un navire ennemi (selon l'adresse), sinon au hasard. */
    private function choisirCase(MoteurDeJeu $moteur, Participant $tireur, float $adresse): array
    {
        $libres = $moteur->casesLibres($tireur->equipe);
        $libresCles = array_flip(array_map(fn ($c) => "{$c[0]},{$c[1]}", $libres));

        if (mt_rand() / mt_getrandmax() < $adresse) {
            foreach ($moteur->navires($moteur->equipeAdverse($tireur))->shuffle() as $navire) {
                foreach ($navire->cases() as [$x, $y]) {
                    if (isset($libresCles["$x,$y"])) {
                        return [$x, $y];
                    }
                }
            }
        }

        return $libres[array_rand($libres)];
    }
}
