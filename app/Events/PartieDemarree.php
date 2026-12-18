<?php

namespace App\Events;

use App\Models\Partie;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Tout le monde a validé son placement : la bataille commence.
 * L'écran d'attente se débloque tout seul et part vers la bataille (maquette 08).
 *
 * Canal : privé "partie.{id}".
 */
class PartieDemarree implements ShouldBroadcastNow
{
    use DiffusionSansErreur, InteractsWithSockets;

    public function __construct(public Partie $partie)
    {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('partie.'.$this->partie->id);
    }

    public function broadcastWith(): array
    {
        return [
            'url' => route('parties.show', $this->partie),
            // Échéance du premier tour (rechargée de toute façon avec la page de la bataille)
            'finTourAt' => $this->partie->fin_tour_at?->getTimestampMs(),
            'maintenant' => now()->getTimestampMs(),
        ];
    }
}
