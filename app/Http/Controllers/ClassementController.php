<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Les meilleurs joueurs : par points (duels en ligne) et par niveau (toutes les parties, IA comprise). */
class ClassementController extends Controller
{
    private const TAILLE = 50;

    public function __invoke(Request $request): View
    {
        $moi = $request->user();
        $joueurs = User::whereNotNull('email_verified_at')->withCount([
            'participations as victoires' => fn ($q) => $q->where('points', '>', 0),
            'participations as defaites' => fn ($q) => $q->where('points', '<=', 0),
        ]);

        // À égalité, le plus ancien compte passe devant : l'ordre ne change pas d'une page à l'autre
        return view('classement', [
            'moi' => $moi,
            'duels' => (clone $joueurs)->whereHas('participations', fn ($q) => $q->whereNotNull('points'))
                ->orderByDesc('points')->orderBy('id')->limit(self::TAILLE)->get(),
            'niveaux' => (clone $joueurs)->where(fn ($q) => $q->where('niveau', '>', 1)->orWhere('xp', '>', 0))
                ->orderByDesc('niveau')->orderByDesc('xp')->orderBy('id')->limit(self::TAILLE)->get(),
            'maPlace' => $moi->placeAuClassement(),
        ]);
    }
}
