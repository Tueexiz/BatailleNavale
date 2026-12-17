<?php

namespace Tests\Feature;

use App\Models\Participant;
use App\Models\Partie;
use App\Models\Salon;
use App\Models\TypeBateau;
use App\Models\User;

/**
 * Outils communs aux tests du multijoueur : créer un salon rempli,
 * lancer la partie, placer des flottes connues.
 */
trait OutilsMultijoueur
{
    /** Crée un salon NvN avec ces joueurs (le 1er est l'hôte), tous prêts, chacun dans l'équipe donnée. */
    protected function salonPret(array $joueursParEquipe, int $tailleEquipe): Salon
    {
        $hote = $joueursParEquipe[1][0];
        $salon = Salon::creerPar($hote, $tailleEquipe);

        foreach ($joueursParEquipe as $equipe => $joueurs) {
            foreach ($joueurs as $joueur) {
                $salon->membres()->syncWithoutDetaching([$joueur->id => ['equipe' => $equipe, 'est_pret' => true]]);
                $salon->membres()->updateExistingPivot($joueur->id, ['equipe' => $equipe, 'est_pret' => true]);
            }
        }

        return $salon;
    }

    /** L'hôte lance la partie depuis le salon. */
    protected function lancer(Salon $salon, bool $avecIa = false): Partie
    {
        $this->actingAs($salon->hote)->postJson("/salons/{$salon->id}/lancer", ['completer_ia' => $avecIa])->assertOk();

        return Partie::latest('id')->firstOrFail();
    }

    /** Flotte rangée en lignes : navire n°i sur la ligne 2i, à partir de la colonne $x. */
    protected function flotteEnLignes(int $x = 0): array
    {
        return TypeBateau::orderBy('id')->get()->values()
            ->map(fn ($t, $i) => ['type_bateau_id' => $t->id, 'x' => $x, 'y' => $i * 2, 'orientation' => 'H'])->all();
    }

    /** Toutes les cases [x, y] de la flotte flotteEnLignes($x). */
    protected function casesDeLaFlotte(int $x = 0): array
    {
        $cases = [];
        foreach (TypeBateau::orderBy('id')->get()->values() as $i => $type) {
            for ($dx = 0; $dx < $type->taille; $dx++) {
                $cases[] = [$x + $dx, $i * 2];
            }
        }

        return $cases;
    }

    protected function placer(Partie $partie, User $joueur, int $x = 0, ?array $caisses = null)
    {
        return $this->actingAs($joueur)->postJson("/parties/{$partie->id}/placement", [
            'navires' => $this->flotteEnLignes($x),
            // Par défaut, 3 caisses sur la ligne 9 de la grille adverse, sous la flotte
            'caisses' => $caisses ?? [['x' => $x, 'y' => 9], ['x' => $x + 1, 'y' => 9], ['x' => $x + 2, 'y' => 9]],
        ]);
    }

    protected function participantDe(Partie $partie, User $joueur): Participant
    {
        return $partie->participants()->where('user_id', $joueur->id)->firstOrFail();
    }
}
