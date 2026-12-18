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

// Canal d'une partie : seuls les participants y ont droit. Il sert deux fois :
//  - en PRIVÉ ("private-partie.{id}") pour recevoir les tirs ;
//  - en PRÉSENCE ("presence-partie.{id}") pour voir tout de suite qui a la page ouverte
//    (affichage « déconnecté / reconnecté »). Ce qu'on renvoie est visible des autres.
// La DÉCISION (forfait, joueur absent) ne dépend pas de ce canal mais du heartbeat.
Broadcast::channel('partie.{partie}', function ($user, Partie $partie) {
    $participant = $partie->participants()->where('user_id', $user->id)->first();
    if (! $participant) {
        return false;
    }

    return ['id' => $user->id, 'participantId' => $participant->id, 'pseudo' => $user->pseudo];
});
