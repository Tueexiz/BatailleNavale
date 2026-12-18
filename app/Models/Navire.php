<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un bateau posé sur une grille pendant une partie. */
class Navire extends Model
{
    protected $table = 'navires';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['est_coule' => 'boolean'];
    }

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /** ETRE_DE_TYPE */
    public function typeBateau(): BelongsTo
    {
        return $this->belongsTo(TypeBateau::class);
    }

    /** EMBARQUER : l'arme équipée au lancement de la partie. */
    public function exemplaireArme(): BelongsTo
    {
        return $this->belongsTo(ExemplaireArme::class);
    }

    /** Liste des cases [x, y] occupées par le navire. */
    public function cases(): array
    {
        $cases = [];
        for ($i = 0; $i < $this->typeBateau->taille; $i++) {
            $cases[] = $this->orientation === 'H'
                ? [$this->x + $i, $this->y]
                : [$this->x, $this->y + $i];
        }

        return $cases;
    }
}
