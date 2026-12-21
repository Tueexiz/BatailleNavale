<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

/** Menu principal (maquette 03). */
class AccueilController extends Controller
{
    public function __invoke(Request $request): View
    {
        $joueur = $request->user();

        return view('accueil', [
            'joueur' => $joueur,
            'amis' => $joueur->amis(),
            // Ma dernière partie non terminée : l'accueil propose de la reprendre
            'partieEnCours' => $joueur->participations()
                ->whereHas('partie', fn ($q) => $q->whereIn('statut', ['placement', 'en_cours']))
                ->latest('id')->first()?->partie,
        ]);
    }
}
