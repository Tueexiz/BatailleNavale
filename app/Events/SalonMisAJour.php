<?php

namespace App\Events;

use App\Models\Salon;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PresenceChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Le salon a changé (arrivée, départ, expulsion, changement d'équipe, prêt…).
 * On envoie l'état COMPLET du salon : chaque navigateur remplace simplement
 * le sien, pas besoin de savoir ce qui a changé.
 *
 * Canal : présence "salon.{id}" (écouté par la page du salon).
 */
class SalonMisAJour implements ShouldBroadcastNow
{
    use DiffusionSansErreur, InteractsWithSockets;

    public function __construct(public Salon $salon)
    {
    }

    public function broadcastOn(): PresenceChannel
    {
        return new PresenceChannel('salon.'.$this->salon->id);
    }

    /** Contenu envoyé : uniquement des infos publiques (pseudo, équipe, prêt). */
    public function broadcastWith(): array
    {
        return ['salon' => $this->salon->etat()];
    }
}
