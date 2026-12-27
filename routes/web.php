<?php

use App\Http\Controllers\AccueilController;
use App\Http\Controllers\AmiController;
use App\Http\Controllers\BoutiqueController;
use App\Http\Controllers\ClassementController;
use App\Http\Controllers\InventaireController;
use App\Http\Controllers\PartieController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\ProfilController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RechercheController;
use App\Http\Controllers\SalonController;
use Illuminate\Support\Facades\Route;

// La racine : le titre 3D et l'inscription ; un joueur connecté va droit à son accueil
Route::get('/', fn () => auth()->check() ? redirect()->route('accueil') : view('auth.register', ['racine' => true]))->name('presentation');
// Les règles se lisent sans compte : c'est aussi la page que Google peut lire
Route::view('/regles', 'regles')->name('regles');

// Pour les moteurs de recherche : l'adresse vient de APP_URL, elle suit donc le nom de domaine
Route::get('/robots.txt', fn () => response("User-agent: *\nDisallow:\n\nSitemap: ".rtrim(config('app.url'), '/')."/sitemap.xml\n")
    ->header('Content-Type', 'text/plain; charset=utf-8'));
Route::get('/sitemap.xml', fn () => response('<?xml version="1.0" encoding="UTF-8"?>'."\n"
    .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
    .collect(['/', '/regles'])->map(fn ($page) => '<url><loc>'.e(rtrim(config('app.url'), '/').$page).'</loc></url>')->implode('')
    .'</urlset>')
    ->header('Content-Type', 'application/xml; charset=utf-8'));

// Le compte reste ouvert sans adresse confirmée : c'est là qu'on corrige une faute de frappe
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::put('/profile/double-verification', [ProfileController::class, 'doubleVerification'])->name('profile.double-verification');
    Route::post('/presence', PresenceController::class)->name('presence'); // heartbeat de toutes les pages
});

// Pour jouer, l'adresse email doit être confirmée (anti-robots)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/accueil', AccueilController::class)->name('accueil');           // Maquette 03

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

    // Chronos (tour et placement) et déconnexion
    Route::post('/parties/{partie}/placement-expire', [PartieController::class, 'placementExpire'])->name('parties.placement.expire');
    Route::post('/parties/{partie}/temps-ecoule', [PartieController::class, 'tempsEcoule'])->name('parties.temps-ecoule');
    Route::post('/parties/{partie}/presence', [PartieController::class, 'presence'])->name('parties.presence');
    Route::post('/parties/{partie}/forfait', [PartieController::class, 'forfait'])->name('parties.forfait');

    // Duel en ligne : recherche automatique d'un adversaire, et classement
    Route::get('/recherche', [RechercheController::class, 'index'])->name('recherche');
    Route::post('/recherche', [RechercheController::class, 'avancer'])->name('recherche.avancer');
    Route::post('/recherche/quitter', [RechercheController::class, 'quitter'])->name('recherche.quitter');
    Route::get('/classement', ClassementController::class)->name('classement');

    // Salons multijoueur (maquette 06)
    Route::get('/salons', [SalonController::class, 'index'])->name('salons.index');
    Route::post('/salons', [SalonController::class, 'creer'])->name('salons.creer');
    Route::post('/salons/rejoindre', [SalonController::class, 'rejoindreParCode'])->name('salons.rejoindre.code');
    Route::get('/salons/{salon}', [SalonController::class, 'show'])->name('salons.show');
    Route::get('/salons/{salon}/etat', [SalonController::class, 'etat'])->name('salons.etat');
    Route::post('/salons/{salon}/presence', [SalonController::class, 'presence'])->name('salons.presence');
    Route::post('/salons/{salon}/rejoindre', [SalonController::class, 'rejoindre'])->name('salons.rejoindre');
    Route::post('/salons/{salon}/quitter', [SalonController::class, 'quitter'])->name('salons.quitter');
    Route::post('/salons/{salon}/equipe', [SalonController::class, 'changerEquipe'])->name('salons.equipe');
    Route::post('/salons/{salon}/pret', [SalonController::class, 'basculerPret'])->name('salons.pret');
    Route::post('/salons/{salon}/expulser/{membre}', [SalonController::class, 'expulser'])->name('salons.expulser');
    Route::post('/salons/{salon}/inviter', [SalonController::class, 'inviter'])->name('salons.inviter');
    Route::post('/salons/{salon}/lancer', [SalonController::class, 'lancer'])->name('salons.lancer');

    // Boutique (maquette 04)
    Route::get('/boutique', [BoutiqueController::class, 'index'])->name('boutique');
    Route::post('/boutique/{arme}/acheter', [BoutiqueController::class, 'acheter'])->name('boutique.acheter');
    Route::post('/boutique/bateaux/{bateau}/acheter', [BoutiqueController::class, 'acheterBateau'])->name('boutique.bateau');

    // Profil, inventaire et amis (maquette 05)
    Route::get('/profil', [ProfilController::class, 'index'])->name('profil');
    Route::post('/inventaire/{exemplaire}/equiper', [InventaireController::class, 'equiper'])->name('inventaire.equiper');
    Route::post('/inventaire/{exemplaire}/desequiper', [InventaireController::class, 'desequiper'])->name('inventaire.desequiper');
    Route::post('/amis', [AmiController::class, 'demander'])->name('amis.demander');
    Route::post('/amis/{ami}/accepter', [AmiController::class, 'accepter'])->name('amis.accepter');
    Route::post('/amis/{ami}/refuser', [AmiController::class, 'refuser'])->name('amis.refuser');
    Route::post('/amis/{ami}/annuler', [AmiController::class, 'annuler'])->name('amis.annuler');
    Route::post('/amis/{ami}/retirer', [AmiController::class, 'retirer'])->name('amis.retirer');
});

require __DIR__.'/auth.php';
