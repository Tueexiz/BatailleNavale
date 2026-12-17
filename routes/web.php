<?php

use App\Http\Controllers\AccueilController;
use App\Http\Controllers\PartieController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SalonController;
use Illuminate\Support\Facades\Route;

// La racine envoie vers l'accueil (le middleware "auth" redirige vers /login si besoin)
Route::redirect('/', '/accueil');

Route::middleware('auth')->group(function () {
    Route::get('/accueil', AccueilController::class)->name('accueil');           // Maquette 03
    Route::view('/regles', 'regles')->name('regles');

    // Parties
    Route::post('/parties/ia', [PartieController::class, 'creerContreIA'])->name('parties.ia');
    Route::get('/parties/{partie}/placement', [PartieController::class, 'placement'])->name('parties.placement'); // Maquette 07
    Route::post('/parties/{partie}/placement', [PartieController::class, 'validerPlacement'])->name('parties.placement.valider');
    Route::get('/parties/{partie}', [PartieController::class, 'show'])->name('parties.show');                     // Maquette 08
    Route::post('/parties/{partie}/tirs', [PartieController::class, 'tirer'])->name('parties.tirer');
    Route::get('/parties/{partie}/fin', [PartieController::class, 'fin'])->name('parties.fin');                   // Maquettes 09 / 10

    // Parties en ligne (1v1 et équipes) : temps réel avec Reverb
    Route::get('/parties/{partie}/etat', [PartieController::class, 'etat'])->name('parties.etat');
    Route::get('/parties/{partie}/allies', [PartieController::class, 'allies'])->name('parties.allies');
    Route::post('/parties/{partie}/abandon', [PartieController::class, 'abandonner'])->name('parties.abandon');

    // Salons multijoueur (maquette 06)
    Route::get('/salons', [SalonController::class, 'index'])->name('salons.index');
    Route::post('/salons', [SalonController::class, 'creer'])->name('salons.creer');
    Route::post('/salons/rejoindre', [SalonController::class, 'rejoindreParCode'])->name('salons.rejoindre.code');
    Route::get('/salons/{salon}', [SalonController::class, 'show'])->name('salons.show');
    Route::get('/salons/{salon}/etat', [SalonController::class, 'etat'])->name('salons.etat');
    Route::post('/salons/{salon}/rejoindre', [SalonController::class, 'rejoindre'])->name('salons.rejoindre');
    Route::post('/salons/{salon}/quitter', [SalonController::class, 'quitter'])->name('salons.quitter');
    Route::post('/salons/{salon}/equipe', [SalonController::class, 'changerEquipe'])->name('salons.equipe');
    Route::post('/salons/{salon}/pret', [SalonController::class, 'basculerPret'])->name('salons.pret');
    Route::post('/salons/{salon}/expulser/{membre}', [SalonController::class, 'expulser'])->name('salons.expulser');
    Route::post('/salons/{salon}/inviter', [SalonController::class, 'inviter'])->name('salons.inviter');
    Route::post('/salons/{salon}/lancer', [SalonController::class, 'lancer'])->name('salons.lancer');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
