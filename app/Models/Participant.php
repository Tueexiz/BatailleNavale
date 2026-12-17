<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Un joueur (ou l'IA) dans une partie donnée. */
class Participant extends Model
{
    protected $table = 'participants';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['est_ia' => 'boolean', 'placement_valide' => 'boolean', 'effets' => 'array'];
    }

    public function partie(): BelongsTo
    {
        return $this->belongsTo(Partie::class);
    }

    /** JOUER (0,1) : null quand c'est l'IA. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** DEPLOYER */
    public function navires(): HasMany
    {
        return $this->hasMany(Navire::class);
    }

    /** POSER */
    public function caissesPosees(): HasMany
    {
        return $this->hasMany(Caisse::class);
    }

    /** RECUPERER */
    public function caissesRecuperees(): HasMany
    {
        return $this->hasMany(Caisse::class, 'recupere_par_id');
    }

    /** EFFECTUER */
    public function tirs(): HasMany
    {
        return $this->hasMany(Tir::class);
    }

    /** Lit un effet en cours (ex. 'tirs_bonus'), avec une valeur par défaut. */
    public function effet(string $cle, mixed $defaut = 0): mixed
    {
        return $this->effets[$cle] ?? $defaut;
    }

    /** Modifie un effet (penser à save() ensuite). */
    public function definirEffet(string $cle, mixed $valeur): void
    {
        $effets = $this->effets ?? [];
        $effets[$cle] = $valeur;
        $this->effets = $effets;
    }

    /** DECLENCHER */
    public function seriesDeclenchees(): HasMany
    {
        return $this->hasMany(SerieDeclenchee::class);
    }
}
