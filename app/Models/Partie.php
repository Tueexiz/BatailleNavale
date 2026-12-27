<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Partie extends Model
{
    protected $table = 'parties';

    protected $fillable = ['salon_id', 'mode', 'taille_grille', 'statut', 'numero_tour', 'fin_placement_at', 'fin_tour_at', 'equipe_gagnante', 'debut_at', 'fin_at'];

    protected function casts(): array
    {
        // fin_tour_at : échéance du tour en cours (null = pas de chrono, ex. contre l'IA)
        // fin_placement_at : échéance du placement en ligne (null = pas de chrono)
        return ['debut_at' => 'datetime', 'fin_at' => 'datetime', 'fin_tour_at' => 'datetime', 'fin_placement_at' => 'datetime'];
    }

    public function salon(): BelongsTo
    {
        return $this->belongsTo(Salon::class);
    }

    /** PARTICIPER */
    public function participants(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    /** Compte au classement : un duel entre deux joueurs. Un salon privé reste amical. */
    public function estClassee(): bool
    {
        return $this->mode === 'joueur' && ! $this->salon?->est_prive;
    }

    /**
     * Taille de la grille selon le nombre de joueurs par équipe.
     * 1 joueur → 10×10. Chaque joueur en plus ajoute de la place pour sa flotte
     * (la surface grandit proportionnellement : 100 cases par joueur).
     */
    public static function tailleGrillePour(int $joueursParEquipe): int
    {
        return (int) ceil(10 * sqrt(max(1, $joueursParEquipe)));
    }
}
