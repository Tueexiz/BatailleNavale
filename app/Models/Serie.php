<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Bonus de série de tirs (scorestreak). */
class Serie extends Model
{
    protected $table = 'series';

    public $timestamps = false;

    protected $fillable = ['nom', 'description', 'tirs_requis', 'effet', 'cible'];
}
