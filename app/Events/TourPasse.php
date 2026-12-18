<?php

namespace App\Events;

use App\Models\Partie;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Le temps du joueur actif est écoulé : son tour est passé (sans tir).
 * Envoyé après POST /parties/{id}/temps-ecoule, ou par la commande parties:verifier-chronos.
 *
 * Contenu : les événements publics (« X n'a pas joué à temps » + les tirs des IA qui ont suivi)
 * et la NOUVELLE échéance du tour, avec l'heure du serveur.
 *
 * Canal : privé "partie.{id}".
 */
class TourPasse implements ShouldBroadcastNow
{
    use DiffusionSansErreur, InteractsWithSockets;

    public function __construct(public Partie $partie, public array $evenements)
    {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('partie.'.$this->partie->id);
    }

    public function broadcastWith(): array
    {
        return [
            'evenements' => TirEffectue::evenementsPublics($this->evenements),
            'finTourAt' => $this->partie->fin_tour_at?->getTimestampMs(),
            'maintenant' => now()->getTimestampMs(),
            'fin' => $this->partie->statut === 'terminee' ? route('parties.fin', $this->partie) : null,
        ];
    }
}
