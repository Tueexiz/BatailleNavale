<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Association DECLENCHER (participant ↔ série). */
class SerieDeclenchee extends Model
{
    protected $table = 'series_declenchees';

    protected $guarded = ['id'];

    public function participant(): BelongsTo
    {
        return $this->belongsTo(Participant::class);
    }

    public function serie(): BelongsTo
    {
        return $this->belongsTo(Serie::class);
    }
}
