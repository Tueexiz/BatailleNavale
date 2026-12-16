<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Entité JOUEUR du MCD. On garde la table "users" car c'est celle
 * qu'utilise l'authentification de Laravel.
 */
class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['pseudo', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** POSSEDER : les armes achetées (un exemplaire par achat). */
    public function exemplaires(): HasMany
    {
        return $this->hasMany(ExemplaireArme::class);
    }

    /** ETRE_AMI côté "demandeur" : les joueurs à qui j'ai envoyé une demande. */
    public function demandesEnvoyees(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'amities', 'demandeur_id', 'receveur_id')
            ->withPivot('statut')->withTimestamps();
    }

    /** ETRE_AMI côté "receveur" : les joueurs qui m'ont envoyé une demande. */
    public function demandesRecues(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'amities', 'receveur_id', 'demandeur_id')
            ->withPivot('statut')->withTimestamps();
    }

    /** Amis confirmés, dans les deux sens. */
    public function amis()
    {
        return $this->demandesEnvoyees()->wherePivot('statut', 'acceptee')->get()
            ->merge($this->demandesRecues()->wherePivot('statut', 'acceptee')->get());
    }

    /** JOUER : toutes mes participations à des parties. */
    public function participations(): HasMany
    {
        return $this->hasMany(Participant::class);
    }

    /** XP nécessaire pour passer au niveau suivant (courbe progressive). */
    public function xpPourNiveauSuivant(): int
    {
        return self::xpRequise($this->niveau);
    }

    /** Formule de la courbe d'XP : 100 × niveau^1,5. Niveau 1 → 100, niveau 5 → 1118, niveau 10 → 3162. */
    public static function xpRequise(int $niveau): int
    {
        return (int) round(100 * $niveau ** 1.5);
    }

    /** Pourcentage de la barre d'XP (pour l'affichage). */
    public function pourcentageXp(): int
    {
        return (int) floor($this->xp / $this->xpPourNiveauSuivant() * 100);
    }

    /**
     * Ajoute de l'XP et fait monter de niveau autant de fois que nécessaire.
     * Retourne le nombre de niveaux gagnés.
     */
    public function gagnerXp(int $quantite): int
    {
        $this->xp += $quantite;
        $niveauxGagnes = 0;

        while ($this->xp >= $this->xpPourNiveauSuivant()) {
            $this->xp -= $this->xpPourNiveauSuivant();
            $this->niveau++;
            $niveauxGagnes++;
        }

        $this->save();

        return $niveauxGagnes;
    }
}
