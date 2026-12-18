<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Une arme achetée par un joueur. Équipée sur 0 ou 1 bateau. */
class ExemplaireArme extends Model
{
    protected $table = 'exemplaires_armes';

    protected $fillable = ['user_id', 'arme_id', 'type_bateau_equipe_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function arme(): BelongsTo
    {
        return $this->belongsTo(Arme::class);
    }

    /** EQUIPER (0,1) */
    public function typeBateauEquipe(): BelongsTo
    {
        return $this->belongsTo(TypeBateau::class, 'type_bateau_equipe_id');
    }
}
