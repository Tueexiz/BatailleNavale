<?php

namespace App\Events;

use App\Models\Salon;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Invitation à un salon, envoyée à UN joueur (par son pseudo).
 * Canal privé "App.Models.User.{id}" : seul ce joueur peut l'écouter
 * (autorisation déjà présente dans routes/channels.php).
 * Le joueur la reçoit sur n'importe quelle page du site (petit encart en bas à droite).
 */
class InvitationSalon implements ShouldBroadcastNow
{
    use DiffusionSansErreur, InteractsWithSockets;

    public function __construct(public Salon $salon, public User $de, public User $invite)
    {
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->invite->id);
    }

    public function broadcastWith(): array
    {
        return [
            'de' => $this->de->pseudo,
            'code' => $this->salon->code,
            'mode' => $this->salon->taille_equipe === 1 ? '1v1' : "{$this->salon->taille_equipe}v{$this->salon->taille_equipe}",
        ];
    }
}
