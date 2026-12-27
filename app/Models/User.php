<?php

namespace App\Models;

use App\Jeu\Classement;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;

/**
 * Entité JOUEUR du MCD. On garde la table "users" car c'est celle
 * qu'utilise l'authentification de Laravel.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    use HasFactory, Notifiable;

    protected $fillable = ['pseudo', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'derniere_activite_at' => 'datetime',
            'double_verification' => 'boolean',
        ];
    }

    /* =====================================================================
     * Emails (textes dans app/Notifications/EmailDuJeu.php)
     * ===================================================================== */

    /** Envoie un email. Renvoie false si le serveur d'emails ne répond pas : la page le dit, au lieu de planter. */
    public function envoyer(Notification $email): bool
    {
        return rescue(function () use ($email) {
            $this->notify($email);

            return true;
        }, false);
    }

    /** Appelé par Laravel à l'inscription, et par « Renvoyer l'email ». */
    public function sendEmailVerificationNotification(): bool
    {
        return $this->envoyer(new VerifyEmail);
    }

    /** L'adresse doit être confirmée : sinon une faute de frappe enfermerait le joueur dehors. */
    public function demandeUnCode(): bool
    {
        return $this->double_verification && $this->hasVerifiedEmail();
    }

    /* =====================================================================
     * Présence (liste d'amis, salon)
     * ===================================================================== */

    /**
     * Note l'activité du joueur (au plus une écriture toutes les 60 s, pour ne pas
     * écrire en base à chaque page). S'il était « hors_ligne », il repasse « en_ligne ».
     */
    public function noterActivite(bool $forcer = false): void
    {
        if (! $forcer && $this->derniere_activite_at?->greaterThan(now()->subMinute())) {
            return;
        }
        $this->derniere_activite_at = now();
        $this->saveQuietly();
        // S'il s'était déconnecté (« hors_ligne »), il repasse « en_ligne »
        self::whereKey($this->id)->where('statut_presence', 'hors_ligne')->update(['statut_presence' => 'en_ligne']);
    }

    /**
     * La page a été FERMÉE (pagehide, cf. resources/js/presence.js) : on « antidate » le
     * dernier signe de vie pour que le joueur soit compté parti dans 10 s (grace_depart),
     * au lieu de 60 s. S'il recharge simplement la page, le heartbeat immédiat de la
     * nouvelle page remet tout à l'heure actuelle.
     */
    public function signalerDepart(): void
    {
        $this->derniere_activite_at = now()->subSeconds(config('jeu.deconnexion.delai_inactivite') - config('jeu.deconnexion.grace_depart'));
        $this->saveQuietly();
    }

    /**
     * La présence AFFICHÉE ($joueur->presence) : statut_presence, sauf si le joueur
     * n'a rien fait depuis plus de 2 minutes (onglet fermé sans se déconnecter) → hors_ligne.
     */
    protected function presence(): Attribute
    {
        return Attribute::make(get: function () {
            $limite = now()->subSeconds(config('jeu.deconnexion.delai_en_ligne'));
            if ($this->derniere_activite_at === null || $this->derniere_activite_at->lessThan($limite)) {
                return 'hors_ligne';
            }

            return $this->statut_presence;
        });
    }

    /** POSSEDER : les armes achetées (un exemplaire par achat). */
    public function exemplaires(): HasMany
    {
        return $this->hasMany(ExemplaireArme::class);
    }

    /** ACQUERIR : les bateaux achetés. Ils remplacent d'office le navire du même type. */
    public function bateaux(): BelongsToMany
    {
        return $this->belongsToMany(Bateau::class)->withTimestamps();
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

    /** Ma partie en ligne pas encore terminée, s'il y en a une. */
    public function partieEnLigne(): ?Partie
    {
        return Partie::where('mode', '!=', 'ia')->whereIn('statut', ['placement', 'en_cours'])
            ->whereHas('participants', fn ($q) => $q->where('user_id', $this->id))->latest('id')->first();
    }

    /** Mon grade de marine, selon mes points (rang, nom, image, grade suivant). */
    public function grade(): array
    {
        return Classement::grade((int) $this->points);
    }

    /** Ma place au classement des duels, ou null si je n'en ai jamais joué. */
    public function placeAuClassement(): ?int
    {
        if (! $this->participations()->whereNotNull('points')->exists()) {
            return null;
        }

        // Même ordre que la page : points, puis le plus ancien compte
        return 1 + self::whereNotNull('email_verified_at')->whereHas('participations', fn ($q) => $q->whereNotNull('points'))
            ->where(fn ($q) => $q->where('points', '>', $this->points)
                ->orWhere(fn ($q) => $q->where('points', $this->points)->where('id', '<', $this->id)))
            ->count();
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
     * Pièces offertes pour les niveaux passés : 50 × chaque nouveau niveau.
     * Ex. du niveau 1 au niveau 3 : 50 × 2 + 50 × 3 = 250.
     */
    public static function primeDeNiveaux(int $niveauDepart, int $niveauxGagnes): int
    {
        return $niveauxGagnes > 0 ? 50 * array_sum(range($niveauDepart + 1, $niveauDepart + $niveauxGagnes)) : 0;
    }

    /**
     * Ajoute de l'XP et fait monter de niveau autant de fois que nécessaire.
     * Chaque niveau passé rapporte des pièces (primeDeNiveaux).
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
        if ($niveauxGagnes > 0) {
            $this->increment('monnaie', self::primeDeNiveaux($this->niveau - $niveauxGagnes, $niveauxGagnes));
        }

        return $niveauxGagnes;
    }
}
