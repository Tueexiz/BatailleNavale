<?php

namespace App\Http\Controllers;

use App\Models\ExemplaireArme;
use App\Models\TypeBateau;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Équiper / déséquiper les armes possédées (onglet Inventaire de la maquette 05). */
class InventaireController extends Controller
{
    /** POST /inventaire/{exemplaire}/equiper */
    public function equiper(Request $request, ExemplaireArme $exemplaire): RedirectResponse
    {
        $this->verifierProprietaire($request, $exemplaire);

        $donnees = $request->validate(['type_bateau_id' => ['required', 'exists:types_bateaux,id']]);
        $type = TypeBateau::findOrFail($donnees['type_bateau_id']);

        // Règle : une arme spécifique ne s'équipe que sur son type de bateau
        if (! $exemplaire->arme->estCompatibleAvec($type)) {
            return $this->retour()->with('erreur', "« {$exemplaire->arme->nom} » ne peut pas être équipée sur un {$type->nom}.");
        }

        DB::transaction(function () use ($request, $exemplaire, $type) {
            // Règle : un seul exemplaire par type de bateau. On libère d'abord l'emplacement
            // (sinon la contrainte unique user_id + type_bateau_equipe_id ferait une erreur).
            ExemplaireArme::where('user_id', $request->user()->id)
                ->where('type_bateau_equipe_id', $type->id)
                ->where('id', '!=', $exemplaire->id)
                ->update(['type_bateau_equipe_id' => null]);

            // Un exemplaire n'est équipé que sur UN bateau : il quitte son ancien emplacement
            $exemplaire->update(['type_bateau_equipe_id' => $type->id]);
        });

        return $this->retour()->with('succes', "« {$exemplaire->arme->nom} » équipée sur le {$type->nom}.");
    }

    /** POST /inventaire/{exemplaire}/desequiper */
    public function desequiper(Request $request, ExemplaireArme $exemplaire): RedirectResponse
    {
        $this->verifierProprietaire($request, $exemplaire);

        $exemplaire->update(['type_bateau_equipe_id' => null]);

        return $this->retour()->with('succes', "« {$exemplaire->arme->nom} » rangée dans l'inventaire.");
    }

    /** Sécurité : un joueur ne touche qu'à SES exemplaires. */
    private function verifierProprietaire(Request $request, ExemplaireArme $exemplaire): void
    {
        abort_unless($exemplaire->user_id === $request->user()->id, 403);
    }

    /** Retour sur la page profil, onglet Inventaire. */
    private function retour(): RedirectResponse
    {
        return redirect()->route('profil', ['onglet' => 'inventaire']);
    }
}
