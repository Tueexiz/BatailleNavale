<?php

namespace App\Events;

use App\Jeu\MoteurDeJeu;
use App\Models\Participant;
use App\Models\Partie;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Un joueur a validé son placement. Sert à mettre à jour l'écran d'attente
 * (« 3 joueurs sur 4 sont prêts ») et, en équipe, à afficher chez les
 * coéquipiers les navires qu'il vient de poser.
 *
 * ATTENTION : on n'envoie PAS la position des navires (les adversaires écoutent
 * aussi ce canal). Chacun recharge ce qu'il a le droit de voir via GET /parties/{id}/etat.
 *
 * Canal : privé "partie.{id}".
 */
class PlacementValide implements ShouldBroadcastNow
{
    use DiffusionSansErreur, InteractsWithSockets;

    public function __construct(public Partie $partie, public Participant $participant)
    {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('partie.'.$this->partie->id);
    }

    public function broadcastWith(): array
    {
        return [
            'participantId' => $this->participant->id,
            'nom' => MoteurDeJeu::nomDe($this->participant),
            'equipe' => $this->participant->equipe,
            'restants' => $this->partie->participants()->where('placement_valide', false)->count(),
        ];
    }
}
