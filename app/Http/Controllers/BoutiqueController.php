<?php

namespace App\Http\Controllers;

use App\Models\Arme;
use App\Models\ExemplaireArme;
use App\Models\TypeBateau;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Boutique d'armes (maquette 04). */
class BoutiqueController extends Controller
{
    /** GET /boutique : le catalogue, avec l'état de chaque arme pour le joueur. */
    public function index(Request $request): View
    {
        $joueur = $request->user();

        return view('boutique', [
            'joueur' => $joueur,
            'armes' => Arme::with('typeBateau')->orderBy('niveau_requis')->get(),
            'typesBateaux' => TypeBateau::orderBy('id')->get(),
            // Nombre d'exemplaires possédés par arme : [arme_id => nombre]
            'possedes' => $joueur->exemplaires()->select('arme_id', DB::raw('count(*) as total'))
                ->groupBy('arme_id')->pluck('total', 'arme_id'),
        ]);
    }

    /** POST /boutique/{arme}/acheter : achète un exemplaire (non équipé). */
    public function acheter(Request $request, Arme $arme): RedirectResponse
    {
        // Tout se passe dans UNE transaction : soit le débit ET l'exemplaire, soit rien.
        $erreur = DB::transaction(function () use ($request, $arme) {
            // lockForUpdate : on verrouille la ligne du joueur. Si deux achats arrivent
            // en même temps, le 2e attend le 1er et relit la monnaie déjà débitée
            // (sinon on pourrait dépenser deux fois les mêmes pièces).
            $joueur = User::whereKey($request->user()->id)->lockForUpdate()->first();

            if ($joueur->niveau < $arme->niveau_requis) {
                return "Niveau {$arme->niveau_requis} requis pour acheter « {$arme->nom} ».";
            }
            if ($joueur->monnaie < $arme->prix) {
                return "Pas assez de pièces pour « {$arme->nom} ».";
            }

            $joueur->monnaie -= $arme->prix;
            $joueur->save();

            ExemplaireArme::create(['user_id' => $joueur->id, 'arme_id' => $arme->id]);

            return null; // pas d'erreur
        });

        if ($erreur) {
            return back()->with('erreur', $erreur);
        }

        return back()->with('succes', "« {$arme->nom} » achetée ! Équipe-la depuis ton inventaire.");
    }
}
