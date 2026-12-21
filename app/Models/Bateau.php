<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bateau vendu dans la boutique (catalogue). Il remplace le navire du même type : même taille,
 * donc pas plus dur à couler, mais son arme est prête plus vite.
 */
class Bateau extends Model
{
    protected $table = 'bateaux';

    public $timestamps = false;

    protected $fillable = ['type_bateau_id', 'nom', 'niveau_requis', 'prix', 'bonus_recharge', 'charge_depart'];

    public function typeBateau(): BelongsTo
    {
        return $this->belongsTo(TypeBateau::class);
    }

    /** Le bonus en une phrase (boutique, inventaire). */
    public function phraseBonus(): string
    {
        return "Son arme se recharge {$this->bonus_recharge} ".($this->bonus_recharge > 1 ? 'tirs' : 'tir').' plus vite'
            .match ((int) $this->charge_depart) {
                0 => '.',
                100 => ', et elle est prête dès le début.',
                default => ", et elle commence chargée à {$this->charge_depart} %.",
            };
    }
}
