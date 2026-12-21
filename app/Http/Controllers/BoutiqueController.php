<?php

namespace App\Http\Controllers;

use App\Models\Arme;
use App\Models\Bateau;
use App\Models\ExemplaireArme;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Boutique : armes et bateaux (maquette 04). */
class BoutiqueController extends Controller
{
    /** GET /boutique : le catalogue, avec l'état de chaque arme pour le joueur. */
    public function index(Request $request): View
    {
        $joueur = $request->user();

        return view('boutique', [
            'joueur' => $joueur,
            'armes' => Arme::with('typeBateau')->orderBy('niveau_requis')->get(),
            'bateaux' => Bateau::with('typeBateau')->orderBy('niveau_requis')->orderBy('id')->get(),
            'mesBateaux' => $joueur->bateaux()->pluck('bateaux.id')->all(),
            // Types de navires qui portent déjà une arme : sans arme, un bateau n'apporte rien
            'typesArmes' => $joueur->exemplaires()->whereNotNull('type_bateau_equipe_id')->pluck('type_bateau_equipe_id')->all(),
            // Nombre d'exemplaires possédés par arme : [arme_id => nombre]
            'possedes' => $joueur->exemplaires()->select('arme_id', DB::raw('count(*) as total'))
                ->groupBy('arme_id')->pluck('total', 'arme_id'),
        ]);
    }

    /** POST /boutique/{arme}/acheter : achète un exemplaire (non équipé). */
    public function acheter(Request $request, Arme $arme): RedirectResponse
    {
        return $this->vendre($request, $arme, "« {$arme->nom} » achetée ! Équipe-la depuis ton inventaire.", function (User $joueur) use ($arme) {
            ExemplaireArme::create(['user_id' => $joueur->id, 'arme_id' => $arme->id]);
        });
    }

    /** POST /boutique/bateaux/{bateau}/acheter : le bateau remplace aussitôt le navire du même type. */
    public function acheterBateau(Request $request, Bateau $bateau): RedirectResponse
    {
        return $this->vendre($request, $bateau, "« {$bateau->nom} » rejoint ta flotte dès la prochaine partie !", function (User $joueur) use ($bateau) {
            if ($joueur->bateaux()->whereKey($bateau->id)->exists()) {
                return "Tu as déjà « {$bateau->nom} ».";
            }
            $joueur->bateaux()->attach($bateau);
        });
    }

    /**
     * Une vente, pour une arme comme pour un bateau : niveau, pièces, livraison, débit.
     * $livrer donne l'article au joueur ; elle peut renvoyer un message pour refuser la vente.
     */
    private function vendre(Request $request, Arme|Bateau $article, string $succes, callable $livrer): RedirectResponse
    {
        // Tout se passe dans UNE transaction : soit le débit ET la livraison, soit rien.
        $erreur = DB::transaction(function () use ($request, $article, $livrer) {
            // lockForUpdate : on verrouille la ligne du joueur. Si deux achats arrivent
            // en même temps, le 2e attend le 1er et relit la monnaie déjà débitée
            // (sinon on pourrait dépenser deux fois les mêmes pièces).
            $joueur = User::whereKey($request->user()->id)->lockForUpdate()->first();

            if ($joueur->niveau < $article->niveau_requis) {
                return "Niveau {$article->niveau_requis} requis pour acheter « {$article->nom} ».";
            }
            if ($joueur->monnaie < $article->prix) {
                return "Pas assez de pièces pour « {$article->nom} ».";
            }
            if ($refus = $livrer($joueur)) {
                return $refus;
            }

            $joueur->monnaie -= $article->prix;
            $joueur->save();

            return null; // pas d'erreur
        });

        return $erreur ? back()->with('erreur', $erreur) : back()->with('succes', $succes);
    }
}
