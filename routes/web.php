<?php

use App\Http\Controllers\AccueilController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

// La racine envoie vers l'accueil (le middleware "auth" redirige vers /login si besoin)
Route::redirect('/', '/accueil');

Route::middleware('auth')->group(function () {
    Route::get('/accueil', AccueilController::class)->name('accueil');           // Maquette 03
    Route::view('/regles', 'regles')->name('regles');
    Route::view('/partie/placement', 'jeu.placement')->name('jeu.placement');   // Maquette 07 (prototype 3D)

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
