<?php

namespace App\Models;

use App\Events\SalonMisAJour;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lobby d'avant-partie (maquette 06), « à la Black Ops 2 » :
 * deux équipes, chacun se met prêt, l'hôte lance.
 *
 * taille_equipe : 1 = 1v1, 2 = 2v2 ... 16 = 16v16.
 * statut : ouvert (on peut rejoindre) | en_partie | ferme (plus personne dedans).
 * est_prive : true = caché de la liste publique (rejoindre par code ou invitation seulement).
 */
class Salon extends Model
{
    protected $table = 'salons';

    protected $fillable = ['code', 'hote_id', 'taille_equipe', 'statut', 'est_prive'];

    protected function casts(): array
    {
        // est_prive : absent de la liste publique, on ne le rejoint que par code ou invitation
        return ['est_prive' => 'boolean'];
    }

    /** Caractères du code : sans 0/O ni 1/I, qu'on confond à l'oral. */
    private const ALPHABET_CODE = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /** HEBERGER */
    public function hote(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hote_id');
    }

    /** REJOINDRE (table de liaison membres_salon) */
    public function membres(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'membres_salon')
            ->withPivot('equipe', 'est_pret')->withTimestamps();
    }

    /** LANCER */
    public function parties(): HasMany
    {
        return $this->hasMany(Partie::class);
    }

    /* =====================================================================
     * Création et code
     * ===================================================================== */

    /** Un code court à partager (ex. "K7QF2M"), unique. */
    public static function genererCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET_CODE[random_int(0, strlen(self::ALPHABET_CODE) - 1)];
            }
        } while (self::where('code', $code)->exists());

        return $code;
    }

    /** L'hôte crée le salon (public ou privé) et s'y place dans l'équipe 1. */
    public static function creerPar(User $hote, int $tailleEquipe, bool $estPrive = false): self
    {
        return DB::transaction(function () use ($hote, $tailleEquipe, $estPrive) {
            self::quitterTousLesSalons($hote);

            $salon = self::create([
                'code' => self::genererCode(),
                'hote_id' => $hote->id,
                'taille_equipe' => $tailleEquipe,
                'statut' => 'ouvert',
                'est_prive' => $estPrive,
            ]);
            $salon->membres()->attach($hote->id, ['equipe' => 1, 'est_pret' => false]);
            self::changerPresence([$hote->id], 'en_salon');

            return $salon;
        });
    }

    /* =====================================================================
     * Membres
     * ===================================================================== */

    public function aPourMembre(User $joueur): bool
    {
        return $this->membres()->where('users.id', $joueur->id)->exists();
    }

    public function estHote(User $joueur): bool
    {
        return $this->hote_id === $joueur->id;
    }

    public function nombreDansEquipe(int $equipe): int
    {
        return $this->membres()->wherePivot('equipe', $equipe)->count();
    }

    public function estComplet(): bool
    {
        return $this->membres()->count() >= 2 * $this->taille_equipe;
    }

    /** Un joueur rejoint : il va dans l'équipe la moins remplie (l'équipe 1 en cas d'égalité). */
    public function ajouterMembre(User $joueur): void
    {
        DB::transaction(function () use ($joueur) {
            // VERROU : deux joueurs qui prennent la dernière place en même temps ne peuvent pas
            // entrer tous les deux. Le 2e attend, relit le salon (complet) et est refusé.
            self::whereKey($this->id)->lockForUpdate()->first();
            $this->refresh();

            if ($this->aPourMembre($joueur)) {
                return; // déjà dedans : rien à faire
            }
            if ($this->statut !== 'ouvert') {
                throw ValidationException::withMessages(['code' => 'Ce salon n\'accepte plus de joueurs.']);
            }
            if ($this->estComplet()) {
                throw ValidationException::withMessages(['code' => 'Ce salon est complet.']);
            }

            self::quitterTousLesSalons($joueur);
            $equipe = $this->nombreDansEquipe(1) <= $this->nombreDansEquipe(2) ? 1 : 2;
            $this->membres()->attach($joueur->id, ['equipe' => $equipe, 'est_pret' => false]);
            self::changerPresence([$joueur->id], 'en_salon');
        });
    }

    /**
     * Un joueur part (ou se fait expulser).
     * Si c'était l'hôte, le membre arrivé le plus tôt devient hôte.
     * S'il n'y a plus personne, le salon est fermé.
     */
    public function retirerMembre(User $joueur): void
    {
        $this->membres()->detach($joueur->id);
        self::changerPresence([$joueur->id], 'en_ligne');

        $suivant = $this->membres()->orderByPivot('created_at')->orderBy('users.id')->first();
        if (! $suivant) {
            $this->update(['statut' => 'ferme']);
        } elseif ($this->hote_id === $joueur->id) {
            $this->update(['hote_id' => $suivant->id]); // transfert de l'hôte
        }
    }

    /**
     * Retire les membres qui ne donnent plus signe de vie depuis plus de 60 s
     * (onglet fermé, connexion perdue). Appelé à chaque chargement de l'état du salon.
     * retirerMembre() s'occupe du transfert de l'hôte. Renvoie true si quelqu'un est parti.
     *
     * Signe de vie = users.derniere_activite_at (heartbeat des pages du site toutes les 15 s).
     * Pendant une partie (statut en_partie), on ne retire personne.
     */
    public function retirerLesInactifs(): bool
    {
        if ($this->statut !== 'ouvert') {
            return false;
        }

        $limite = now()->subSeconds(config('jeu.deconnexion.delai_inactivite'));
        $inactifs = $this->membres()->get()->filter(function (User $membre) use ($limite) {
            // Pas encore d'activité notée : on se base sur son arrivée dans le salon
            $dernierSigne = $membre->derniere_activite_at ?? $membre->pivot->updated_at;

            return $dernierSigne->lessThan($limite);
        });

        foreach ($inactifs as $membre) {
            $this->retirerMembre($membre);
            $this->refresh(); // l'hôte a pu changer
        }

        return $inactifs->isNotEmpty();
    }

    /** Un joueur ne peut être que dans un salon à la fois. */
    public static function quitterTousLesSalons(User $joueur): void
    {
        $salons = self::where('statut', '!=', 'ferme')
            ->whereHas('membres', fn ($q) => $q->where('users.id', $joueur->id))->get();

        foreach ($salons as $salon) {
            $salon->retirerMembre($joueur);
            // Les autres membres de l'ancien salon voient le départ en direct
            SalonMisAJour::diffuser($salon);
        }
    }

    /** Passe dans l'autre équipe, s'il y reste de la place. Le joueur n'est plus prêt. */
    public function changerEquipe(User $joueur): void
    {
        $actuelle = $this->membres()->where('users.id', $joueur->id)->first()->pivot->equipe;
        $autre = $actuelle === 1 ? 2 : 1;

        if ($this->nombreDansEquipe($autre) >= $this->taille_equipe) {
            throw ValidationException::withMessages(['equipe' => "L'équipe $autre est complète."]);
        }

        $this->membres()->updateExistingPivot($joueur->id, ['equipe' => $autre, 'est_pret' => false]);
    }

    public function basculerPret(User $joueur): void
    {
        $pret = (bool) $this->membres()->where('users.id', $joueur->id)->first()->pivot->est_pret;
        $this->membres()->updateExistingPivot($joueur->id, ['est_pret' => ! $pret]);
    }

    /* =====================================================================
     * Lancement
     * ===================================================================== */

    /**
     * Pourquoi l'hôte ne peut-il pas encore lancer ? null = il peut.
     *  - sans IA : les deux équipes doivent être complètes (donc équilibrées) ;
     *  - avec IA (mode équipe seulement) : les places vides seront prises par des IA ;
     *  - dans tous les cas, tous les joueurs présents doivent être prêts.
     */
    public function raisonBlocageLancement(bool $completerAvecIa = false): ?string
    {
        if ($this->statut !== 'ouvert') {
            return 'Une partie est déjà en cours.';
        }
        if ($completerAvecIa && $this->taille_equipe < 2) {
            return 'Les IA ne complètent que les parties en équipe.';
        }

        $equipe1 = $this->nombreDansEquipe(1);
        $equipe2 = $this->nombreDansEquipe(2);

        if (! $completerAvecIa && ($equipe1 < $this->taille_equipe || $equipe2 < $this->taille_equipe)) {
            return 'Les équipes ne sont pas complètes.';
        }
        if ($this->membres()->wherePivot('est_pret', false)->exists()) {
            return 'Tous les joueurs ne sont pas prêts.';
        }

        return null;
    }

    /** La partie lancée depuis ce salon qui n'est pas encore terminée (s'il y en a une). */
    public function partieEnCours(): ?Partie
    {
        return $this->parties()->where('statut', '!=', 'terminee')->latest('id')->first();
    }

    /** Après une partie : le salon se rouvre, tout le monde redevient « pas prêt ». */
    public function rouvrir(): void
    {
        if ($this->statut !== 'en_partie') {
            return;
        }
        $this->update(['statut' => 'ouvert']);
        foreach ($this->membres as $membre) {
            $this->membres()->updateExistingPivot($membre->id, ['est_pret' => false]);
        }
    }

    /* =====================================================================
     * Affichage
     * ===================================================================== */

    /**
     * L'état du salon envoyé au navigateur (page + événement SalonMisAJour).
     * Que des informations publiques : pseudo, niveau, équipe, prêt.
     */
    public function etat(): array
    {
        $membres = $this->membres()->orderByPivot('created_at')->orderBy('users.id')->get();
        $partie = $this->partieEnCours();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'tailleEquipe' => $this->taille_equipe,
            'mode' => $this->taille_equipe === 1 ? '1v1' : "{$this->taille_equipe}v{$this->taille_equipe}",
            'statut' => $this->statut,
            'estPrive' => $this->est_prive,
            'hoteId' => $this->hote_id,
            'membres' => $membres->map(fn (User $m) => [
                'id' => $m->id,
                'pseudo' => $m->pseudo,
                'niveau' => $m->niveau,
                'grade' => $m->grade(),
                'equipe' => (int) $m->pivot->equipe,
                'pret' => (bool) $m->pivot->est_pret,
            ])->values()->all(),
            'raisonBlocage' => $this->raisonBlocageLancement(),
            'raisonBlocageAvecIa' => $this->taille_equipe > 1 ? $this->raisonBlocageLancement(true) : 'Mode 1v1',
            'urlPartie' => $partie ? route('parties.show', $partie) : null,
        ];
    }

    /** Met à jour users.statut_presence (hors_ligne | en_ligne | en_salon | en_partie). */
    public static function changerPresence(array $idsJoueurs, string $statut): void
    {
        User::whereIn('id', $idsJoueurs)->update(['statut_presence' => $statut]);
    }
}
