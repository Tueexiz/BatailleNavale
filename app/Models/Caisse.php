<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Caisse extends Model
{
    protected $table = 'caisses';

    public $timestamps = false;

    protected $guarded = ['id'];

    /** POSER */
    public function poseur(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'participant_id');
    }

    /** RECUPERER (0,1) */
    public function recuperePar(): BelongsTo
    {
        return $this->belongsTo(Participant::class, 'recupere_par_id');
    }
}
