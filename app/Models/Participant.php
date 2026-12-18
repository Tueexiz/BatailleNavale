<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** Un joueur (ou l'IA) dans une partie donnée. */
class Participant extends Model
{
    protected $table = 'participants';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['est_ia' => 'boolean', 'placement_valide' => 'boolean', 'effets' => 'array', 'derniere_activite_at' => 'datetime'];
    }

    public function partie(): BelongsTo
    {
        return $this->belongsTo(Partie::class);
    }

    /** JOUER (0,1) : null quand c'est l'IA. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** DEPLOYER */
    public function navires(): HasMany
    {
        return $this->hasMany(Navire::class);
    }

    /** POSER */
    public function caissesPosees(): HasMany
    {
        return $this->hasMany(Caisse::class);
    }

    /** RECUPERER */
    public function caissesRecuperees(): HasMany
    {
        return $this->hasMany(Caisse::class, 'recupere_par_id');
    }

    /** EFFECTUER */
    public function tirs(): HasMany
    {
        return $this->hasMany(Tir::class);
    }

    /** Lit un effet en cours (ex. 'tirs_bonus'), avec une valeur par défaut. */
    public function effet(string $cle, mixed $defaut = 0): mixed
    {
        return $this->effets[$cle] ?? $defaut;
    }

    /** Modifie un effet (penser à save() ensuite). */
    public function definirEffet(string $cle, mixed $valeur): void
    {
        $effets = $this->effets ?? [];
        $effets[$cle] = $valeur;
        $this->effets = $effets;
    }

    /* =====================================================================
     * Présence (cf. obsidian/Chrono et déconnexion.md)
     * ===================================================================== */

    /**
     * Le joueur donne signe de vie (heartbeat, tir...).
     * $actif = il a vraiment fait quelque chose (souris, clavier) : on remet alors
     * son compteur de tours manqués à 0. Un onglet ouvert mais abandonné ne suffit pas.
     */
    public function signeDeVie(bool $actif = true): void
    {
        $this->derniere_activite_at = now();
        if ($actif) {
            $this->tours_manques = 0;
        }
        $this->save();
        $this->user?->noterActivite(forcer: true);
    }

    /**
     * Le joueur a FERMÉ la page de la partie (pagehide) : il sera compté déconnecté dans
     * 10 s (grace_depart) s'il ne revient pas, au lieu de 60 s. Même idée que User::signalerDepart().
     */
    public function signalerDepart(): void
    {
        $this->derniere_activite_at = now()->subSeconds(config('jeu.deconnexion.delai_inactivite') - config('jeu.deconnexion.grace_depart'));
        $this->save();
        $this->user?->signalerDepart();
    }

    /**
     * Le serveur considère-t-il ce joueur comme DÉCONNECTÉ ?
     *  - il a laissé passer 3 tours d'affilée, OU
     *  - il n'a plus donné signe de vie depuis plus de 60 s.
     * Une IA n'est jamais déconnectée.
     */
    public function estDeconnecte(): bool
    {
        return ! $this->est_ia && now()->greaterThan($this->deconnecteA());
    }

    /** À partir de quand ce joueur sera déconnecté s'il ne donne plus signe de vie. */
    public function deconnecteA(): Carbon
    {
        if ($this->tours_manques >= config('jeu.deconnexion.tours_manques_max')) {
            return now()->subSecond(); // déjà déconnecté
        }
        $dernierSigne = $this->derniere_activite_at ?? $this->created_at;

        return $dernierSigne->copy()->addSeconds(config('jeu.deconnexion.delai_inactivite'));
    }

    /** DECLENCHER */
    public function seriesDeclenchees(): HasMany
    {
        return $this->hasMany(SerieDeclenchee::class);
    }
}
