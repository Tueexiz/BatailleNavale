<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Gestion des amis (onglet Amis de la maquette 05).
 * Table "amities" : demandeur_id → receveur_id, statut = en_attente | acceptee.
 */
class AmiController extends Controller
{
    /** POST /amis : envoie une demande d'ami à un joueur (cherché par pseudo). */
    public function demander(Request $request): RedirectResponse
    {
        $donnees = $request->validate(['pseudo' => ['required', 'string', 'max:30']]);
        $moi = $request->user();

        $autre = User::where('pseudo', $donnees['pseudo'])->first();
        if (! $autre) {
            return $this->retour()->with('erreur', "Aucun joueur nommé « {$donnees['pseudo']} ».");
        }
        if ($autre->id === $moi->id) {
            return $this->retour()->with('erreur', 'Tu ne peux pas te demander toi-même en ami.');
        }

        // Y a-t-il déjà une ligne entre nous, dans un sens ou dans l'autre ?
        $dejaEnvoyee = $moi->demandesEnvoyees()->where('users.id', $autre->id)->first();
        $dejaRecue = $moi->demandesRecues()->where('users.id', $autre->id)->first();

        if ($dejaEnvoyee || $dejaRecue?->pivot->statut === 'acceptee') {
            $dejaAmis = ($dejaEnvoyee ?? $dejaRecue)->pivot->statut === 'acceptee';

            return $this->retour()->with('erreur', $dejaAmis ? "Tu es déjà ami avec {$autre->pseudo}." : "Une demande est déjà en attente pour {$autre->pseudo}.");
        }

        // Demande croisée : il m'avait déjà invité, on accepte directement
        if ($dejaRecue) {
            $moi->demandesRecues()->updateExistingPivot($autre->id, ['statut' => 'acceptee']);

            return $this->retour()->with('succes', "{$autre->pseudo} t'avait déjà invité : vous êtes amis !");
        }

        $moi->demandesEnvoyees()->attach($autre->id, ['statut' => 'en_attente']);

        return $this->retour()->with('succes', "Demande envoyée à {$autre->pseudo}.");
    }

    /** POST /amis/{ami}/accepter : j'accepte une demande REÇUE. */
    public function accepter(Request $request, User $ami): RedirectResponse
    {
        $demande = $request->user()->demandesRecues()->wherePivot('statut', 'en_attente')->where('users.id', $ami->id)->exists();
        abort_unless($demande, 404);

        $request->user()->demandesRecues()->updateExistingPivot($ami->id, ['statut' => 'acceptee']);

        return $this->retour()->with('succes', "Tu es maintenant ami avec {$ami->pseudo}.");
    }

    /** POST /amis/{ami}/refuser : je refuse une demande reçue (la ligne est supprimée). */
    public function refuser(Request $request, User $ami): RedirectResponse
    {
        $moi = $request->user();
        $demande = $moi->demandesRecues()->wherePivot('statut', 'en_attente')->where('users.id', $ami->id)->exists();
        abort_unless($demande, 404);

        $moi->demandesRecues()->detach($ami->id);

        return $this->retour()->with('succes', "Demande de {$ami->pseudo} refusée.");
    }

    /** POST /amis/{ami}/annuler : j'annule une demande ENVOYÉE, encore en attente. */
    public function annuler(Request $request, User $ami): RedirectResponse
    {
        $moi = $request->user();
        $demande = $moi->demandesEnvoyees()->wherePivot('statut', 'en_attente')->where('users.id', $ami->id)->exists();
        abort_unless($demande, 404);

        $moi->demandesEnvoyees()->detach($ami->id);

        return $this->retour()->with('succes', "Demande à {$ami->pseudo} annulée.");
    }

    /** POST /amis/{ami}/retirer : je retire un ami (quel que soit le sens de la demande d'origine). */
    public function retirer(Request $request, User $ami): RedirectResponse
    {
        $moi = $request->user();
        $moi->demandesEnvoyees()->wherePivot('statut', 'acceptee')->detach($ami->id);
        $moi->demandesRecues()->wherePivot('statut', 'acceptee')->detach($ami->id);

        return $this->retour()->with('succes', "{$ami->pseudo} a été retiré de tes amis.");
    }

    private function retour(): RedirectResponse
    {
        return redirect()->route('profil', ['onglet' => 'amis']);
    }
}
