<?php

use App\Models\Partie;
use App\Models\Salon;
use Illuminate\Support\Facades\Broadcast;

/*
 * Qui a le droit d'écouter quel canal ?
 * Echo demande l'autorisation à Laravel (POST /broadcasting/auth) avant de
 * s'abonner à un canal privé ou de présence. Chaque fonction ci-dessous
 * renvoie true/false (privé) ou les infos du joueur (présence).
 */

// Canal privé d'un joueur : ses invitations à un salon
Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

// Canal de PRÉSENCE d'un salon : seuls ses membres. Ce qu'on renvoie ici est
// visible par les autres membres (liste des joueurs connectés à la page).
Broadcast::channel('salon.{salon}', function ($user, Salon $salon) {
    if (! $salon->aPourMembre($user)) {
        return false;
    }

    return ['id' => $user->id, 'pseudo' => $user->pseudo];
});

// Canal PRIVÉ d'une partie : seuls les participants peuvent écouter les tirs.
Broadcast::channel('partie.{partie}', function ($user, Partie $partie) {
    return $partie->participants()->where('user_id', $user->id)->exists();
});
