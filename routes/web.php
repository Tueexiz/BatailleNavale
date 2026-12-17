<?php

use App\Http\Controllers\AccueilController;
use App\Http\Controllers\PartieController;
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

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
