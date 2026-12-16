<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tir extends Model
{
    protected $table = 'tirs';

    protected $guarded = ['id'];

    /** EFFECTUER */
    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    /** TOUCHER (0,1) */
    public function navireTouche(): BelongsTo
    {
        return $this->belongsTo(Navire::class, 'navire_touche_id');
    }

    /** UTILISER (0,1) */
    public function arme(): BelongsTo
    {
        return $this->belongsTo(Arme::class);
    }
}
