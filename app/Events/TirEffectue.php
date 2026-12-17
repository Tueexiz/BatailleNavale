<?php

namespace App\Events;

use App\Models\Participant;
use App\Models\Partie;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Un joueur a tiré (exemple du cahier des charges).
 *
 * Contenu : la liste des événements PUBLICS du tour (case visée, résultat,
 * navire coulé, série…). Jamais la position d'un navire encore à flot.
 * Après l'animation, chaque navigateur recharge SON état via GET /parties/{id}/etat
 * (EtatPartie::pour($moi) : chacun ne reçoit que ce qu'il a le droit de voir).
 *
 * Canal : privé "partie.{id}" (seuls les participants peuvent l'écouter, cf. routes/channels.php).
 */
class TirEffectue implements ShouldBroadcastNow
{
    use DiffusionSansErreur, InteractsWithSockets;

    /** Pour chaque type d'événement du moteur : les clés qu'on a le droit de diffuser. */
    private const CLES_PUBLIQUES = [
        'tir' => ['type', 'equipe', 'tireur', 'x', 'y', 'resultat', 'caisse', 'navire'],
        'arme' => ['type', 'equipe', 'tireur', 'nom', 'navire'],
        'revelation' => ['type', 'equipe', 'tireur'],
        'serie' => ['type', 'equipe', 'tireur', 'nom', 'description'],
        'tir_bonus' => ['type', 'equipe', 'tireur', 'restants'],
        'tour_passe' => ['type', 'equipe', 'tireur', 'participantId', 'toursManques'],
        'fin' => ['type', 'equipe_gagnante'],
    ];

    public function __construct(public Partie $partie, public ?Participant $tireur, public array $evenements)
    {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('partie.'.$this->partie->id);
    }

    public function broadcastWith(): array
    {
        return [
            'tireurId' => $this->tireur?->id,
            'evenements' => self::evenementsPublics($this->evenements),
            // Chrono du tour suivant (l'heure du serveur sert à corriger l'horloge du navigateur)
            'finTourAt' => $this->partie->fin_tour_at?->getTimestampMs(),
            'maintenant' => now()->getTimestampMs(),
            'fin' => $this->partie->statut === 'terminee' ? route('parties.fin', $this->partie) : null,
        ];
    }

    /**
     * Filtre « liste blanche » : on ne garde que les clés connues.
     * Le navire n'est décrit (position comprise) que s'il est COULÉ : il est alors visible de tous.
     */
    public static function evenementsPublics(array $evenements): array
    {
        $publics = [];
        foreach ($evenements as $evenement) {
            $cles = self::CLES_PUBLIQUES[$evenement['type']] ?? [];
            $public = array_intersect_key($evenement, array_flip($cles));
            if (($public['resultat'] ?? null) !== 'coule') {
                unset($public['navire']);
            }
            if ($public) {
                $publics[] = $public;
            }
        }

        return $publics;
    }
}
