<?php

namespace App\Models;

use App\Jeu\MoteurDeJeu;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Un joueur qui cherche un adversaire. Sa page redemande toutes les 3 s : le premier qui trouve crée le duel. */
class Recherche extends Model
{
    /** Sans nouvelles de la page depuis N secondes : le joueur est parti. */
    public const DELAI = 10;

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['vue_at' => 'datetime'];
    }

    public static function actives()
    {
        return self::where('vue_at', '>=', now()->subSeconds(self::DELAI));
    }

    /**
     * Le duel de ce joueur, ou null s'il doit encore attendre.
     * L'écriture vient EN PREMIER : elle prend le verrou de la base. Deux joueurs qui cherchent
     * au même instant passent donc l'un après l'autre, et le second trouve le premier.
     */
    public static function avancer(User $joueur): ?Partie
    {
        return DB::transaction(function () use ($joueur) {
            self::upsert([['user_id' => $joueur->id, 'vue_at' => now()]], ['user_id'], ['vue_at']);

            // Un autre joueur m'a déjà trouvé (ou j'ai déjà une partie en ligne à finir)
            $partie = $joueur->partieEnLigne();
            if (! $partie) {
                $adversaire = User::whereIn('id', self::actives()->where('user_id', '!=', $joueur->id)->select('user_id'))
                    ->orderByRaw('abs(points - ?)', [$joueur->points])->first(); // le plus proche au classement
                if (! $adversaire) {
                    return null;
                }
                foreach ([$joueur, $adversaire] as $trouve) {
                    Salon::quitterTousLesSalons($trouve);
                }
                self::whereKey($adversaire->id)->delete();
                $partie = MoteurDeJeu::creerDuel($joueur, $adversaire);
            }
            self::whereKey($joueur->id)->delete();

            return $partie;
        });
    }
}
