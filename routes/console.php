<?php

use App\Events\PartieTerminee;
use App\Events\TourPasse;
use App\Http\Controllers\PartieController;
use App\Jeu\MoteurDeJeu;
use App\Models\Partie;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\ValidationException;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * FILET DE SÉCURITÉ du chrono (pour la production).
 * D'habitude, ce sont les navigateurs qui appellent POST /parties/{id}/temps-ecoule.
 * Si plus personne n'a la page ouverte, cette commande fait passer les tours expirés.
 * Elle gère aussi le chrono de PLACEMENT (placement automatique des retardataires)
 * et les parties ABANDONNÉES (tous les humains partis depuis 5 min : fin sans vainqueur).
 * Planifiée chaque minute ci-dessous : lancer `php artisan schedule:work` (dev) ou un cron (prod).
 */
Artisan::command('parties:verifier-chronos', function () {
    // 1. Placements expirés : flotte au hasard pour ceux qui n'ont pas validé, puis la partie démarre
    $enPlacement = Partie::where('statut', 'placement')->whereNotNull('fin_placement_at')->where('fin_placement_at', '<=', now())->get();
    foreach ($enPlacement as $partie) {
        try {
            $resultat = (new MoteurDeJeu($partie))->placementExpire();
            PartieController::diffuserPlacementAutomatique($partie->fresh(), $resultat);
            $this->info("Partie {$partie->id} : placement automatique, la partie démarre.");
        } catch (ValidationException) {
            // Un navigateur a été plus rapide : rien à faire
        }
    }

    // 2. Parties abandonnées par TOUS les humains : terminées sans vainqueur
    //    (sinon elles avanceraient d'un tour par minute, à l'infini)
    foreach (Partie::where('statut', 'en_cours')->where('mode', '!=', 'ia')->get() as $partie) {
        if ((new MoteurDeJeu($partie))->terminerSiAbandonnee()) {
            PartieTerminee::diffuser($partie->fresh(), 'abandonnee', '');
            $this->info("Partie {$partie->id} : abandonnée par tous les joueurs, terminée sans vainqueur.");
        }
    }

    // 3. Tours expirés
    $parties = Partie::where('statut', 'en_cours')->whereNotNull('fin_tour_at')->where('fin_tour_at', '<=', now())->get();

    foreach ($parties as $partie) {
        try {
            $evenements = (new MoteurDeJeu($partie))->tempsEcoule();
            TourPasse::diffuser($partie->fresh(), $evenements);
            $this->info("Partie {$partie->id} : tour passé.");
        } catch (ValidationException) {
            // Un navigateur a été plus rapide : le tour est déjà passé, rien à faire
        }
    }
})->purpose('Placements et tours dont le chrono est écoulé');

Schedule::command('parties:verifier-chronos')->everyMinute();
