<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/** Un joueur cherche un adversaire : les joueurs présents sur le site le voient et peuvent le rejoindre. */
class RechercheLancee implements ShouldBroadcastNow
{
    use DiffusionSansErreur, InteractsWithSockets;

    /** @param array<int> $idsPrevenus */
    public function __construct(public User $joueur, private array $idsPrevenus)
    {
    }

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel("App.Models.User.$id"), $this->idsPrevenus);
    }

    public function broadcastWith(): array
    {
        return ['de' => $this->joueur->pseudo, 'grade' => $this->joueur->grade()['nom']];
    }
}
