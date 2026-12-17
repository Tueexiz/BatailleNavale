<?php

use App\Http\Controllers\AccueilController;
use App\Http\Controllers\AmiController;
use App\Http\Controllers\BoutiqueController;
use App\Http\Controllers\InventaireController;
use App\Http\Controllers\PartieController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ProfileController;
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

    // Boutique (maquette 04)
    Route::get('/boutique', [BoutiqueController::class, 'index'])->name('boutique');
    Route::post('/boutique/{arme}/acheter', [BoutiqueController::class, 'acheter'])->name('boutique.acheter');

    // Profil, inventaire et amis (maquette 05)
    Route::get('/profil', [ProfilController::class, 'index'])->name('profil');
    Route::post('/inventaire/{exemplaire}/equiper', [InventaireController::class, 'equiper'])->name('inventaire.equiper');
    Route::post('/inventaire/{exemplaire}/desequiper', [InventaireController::class, 'desequiper'])->name('inventaire.desequiper');
    Route::post('/amis', [AmiController::class, 'demander'])->name('amis.demander');
    Route::post('/amis/{ami}/accepter', [AmiController::class, 'accepter'])->name('amis.accepter');
    Route::post('/amis/{ami}/refuser', [AmiController::class, 'refuser'])->name('amis.refuser');
    Route::post('/amis/{ami}/annuler', [AmiController::class, 'annuler'])->name('amis.annuler');
    Route::post('/amis/{ami}/retirer', [AmiController::class, 'retirer'])->name('amis.retirer');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
