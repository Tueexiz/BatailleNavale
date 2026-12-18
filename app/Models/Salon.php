<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Lobby d'avant-partie. */
class Salon extends Model
{
    protected $table = 'salons';

    protected $fillable = ['code', 'hote_id', 'taille_equipe', 'statut'];

    /** HEBERGER */
    public function hote(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hote_id');
    }

    /** REJOINDRE (table de liaison membres_salon) */
    public function membres(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'membres_salon')
            ->withPivot('equipe', 'est_pret')->withTimestamps();
    }

    /** LANCER */
    public function parties(): HasMany
    {
        return $this->hasMany(Partie::class);
    }
}
