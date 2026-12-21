<?php

namespace App\Http\Controllers;

use App\Models\Caisse;
use App\Models\ExemplaireArme;
use App\Models\TypeBateau;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Profil, inventaire et amis : une page, trois onglets (maquette 05). */
class ProfilController extends Controller
{
    public function index(Request $request): View
    {
        $joueur = $request->user();

        // Les parties terminées auxquelles j'ai participé, les plus récentes d'abord
        $participations = $joueur->participations()
            ->whereHas('partie', fn ($q) => $q->where('statut', 'terminee'))
            ->with('partie.participants.user')
            ->get()
            ->sortByDesc(fn ($p) => $p->partie->fin_at);

        // J'ai gagné quand mon équipe est l'équipe gagnante de la partie.
        // Partie abandonnée par tous (equipe_gagnante = null) : ni victoire, ni défaite.
        $victoires = $participations->filter(fn ($p) => $p->equipe === $p->partie->equipe_gagnante)->count();
        $sansVainqueur = $participations->filter(fn ($p) => $p->partie->equipe_gagnante === null)->count();
        $nbParties = $participations->count();
        $tirs = $participations->sum('nb_tirs');

        $stats = [
            'parties' => $nbParties,
            'victoires' => $victoires,
            'defaites' => $nbParties - $victoires - $sansVainqueur,
            'sans_vainqueur' => $sansVainqueur,
            'ratio' => $nbParties ? round($victoires / $nbParties * 100) : 0,
            'precision' => $tirs ? round($participations->sum('nb_touches') / $tirs * 100) : 0,
            'meilleure_serie' => $participations->max('meilleure_serie') ?? 0,
            'caisses' => Caisse::whereIn('recupere_par_id', $participations->pluck('id'))->count(),
        ];

        // Recherche d'un joueur par pseudo (onglet Amis), sans moi-même
        $recherche = trim((string) $request->query('recherche', ''));
        $resultats = $recherche === '' ? collect() : User::where('pseudo', 'like', "%{$recherche}%")
            ->where('id', '!=', $joueur->id)->orderBy('pseudo')->limit(10)->get();

        $onglet = in_array($request->query('onglet'), ['profil', 'inventaire', 'amis'], true)
            ? $request->query('onglet')
            : ($recherche !== '' ? 'amis' : 'profil');

        return view('profil', [
            'joueur' => $joueur,
            'onglet' => $onglet,
            'stats' => $stats,
            'historique' => $participations->take(10),
            'typesBateaux' => TypeBateau::orderBy('id')->get(),
            'bateaux' => $joueur->bateaux()->get()->keyBy('type_bateau_id'),
            'exemplaires' => $joueur->exemplaires()->with('arme.typeBateau')->orderBy('arme_id')->get(),
            'amis' => $joueur->amis()->sortBy('pseudo'),
            'demandesRecues' => $joueur->demandesRecues()->wherePivot('statut', 'en_attente')->get(),
            'demandesEnvoyees' => $joueur->demandesEnvoyees()->wherePivot('statut', 'en_attente')->get(),
            'recherche' => $recherche,
            'resultats' => $resultats,
        ]);
    }
}
