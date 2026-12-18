<?php

namespace App\Events;

use App\Models\Partie;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Fin de partie hors d'un tir : un joueur a abandonné, une victoire par forfait
 * (tous les adversaires étaient déconnectés), ou une partie abandonnée par tous
 * les joueurs (terminée sans vainqueur par la commande planifiée).
 * (Une fin « normale » arrive déjà dans TirEffectue, avec l'événement "fin".)
 *
 * Canal : privé "partie.{id}".
 */
class PartieTerminee implements ShouldBroadcastNow
{
    use DiffusionSansErreur, InteractsWithSockets;

    public function __construct(public Partie $partie, public string $raison, public string $par)
    {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('partie.'.$this->partie->id);
    }

    public function broadcastWith(): array
    {
        return [
            'raison' => $this->raison, // 'abandon' | 'forfait' | 'abandonnee' (tout le monde est parti : sans vainqueur)
            'par' => $this->par, // pseudo de celui qui a abandonné (ou qui a réclamé la victoire par forfait)
            'equipeGagnante' => $this->partie->equipe_gagnante,
            'url' => route('parties.fin', $this->partie),
        ];
    }
}
