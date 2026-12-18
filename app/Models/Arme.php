<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Arme spéciale vendue dans la boutique (catalogue). */
class Arme extends Model
{
    protected $table = 'armes';

    public $timestamps = false;

    protected $fillable = ['nom', 'description', 'niveau_requis', 'prix', 'recharge_tirs', 'effet', 'type_bateau_id'];

    /** COMPATIBLE (0,1) : null = arme universelle. */
    public function typeBateau(): BelongsTo
    {
        return $this->belongsTo(TypeBateau::class);
    }

    /** CORRESPONDRE : les exemplaires achetés de cette arme. */
    public function exemplaires(): HasMany
    {
        return $this->hasMany(ExemplaireArme::class);
    }

    public function estUniverselle(): bool
    {
        return $this->type_bateau_id === null;
    }

    public function estCompatibleAvec(TypeBateau $type): bool
    {
        return $this->estUniverselle() || $this->type_bateau_id === $type->id;
    }
}
