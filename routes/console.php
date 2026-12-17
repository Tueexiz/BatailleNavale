<?php

use App\Events\TourPasse;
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
 * Planifiée chaque minute ci-dessous : lancer `php artisan schedule:work` (dev) ou un cron (prod).
 */
Artisan::command('parties:verifier-chronos', function () {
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
})->purpose('Fait passer les tours dont le chrono est écoulé');

Schedule::command('parties:verifier-chronos')->everyMinute();
