<?php

namespace App\Events;

use App\Models\Partie;
use App\Models\Salon;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * L'hôte a lancé la partie : tous les membres du salon partent
 * vers la page de placement (maquette 07).
 *
 * Canal : présence "salon.{id}".
 */
class PartieLancee implements ShouldBroadcastNow
{
    use DiffusionSansErreur, InteractsWithSockets;

    public function __construct(public Salon $salon, public Partie $partie)
    {
    }

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('salon.'.$this->salon->id);
    }

    public function broadcastWith(): array
    {
        return ['url' => route('parties.placement', $this->partie)];
    }
}
