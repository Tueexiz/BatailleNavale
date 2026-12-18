<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Les 5 classes de navires (catalogue). */
class TypeBateau extends Model
{
    protected $table = 'types_bateaux';

    public $timestamps = false;

    protected $fillable = ['nom', 'taille'];

    /** COMPATIBLE : armes spécifiques à ce type. */
    public function armes(): HasMany
    {
        return $this->hasMany(Arme::class);
    }
}
