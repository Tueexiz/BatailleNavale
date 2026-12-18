<?php

namespace App\Events;

use Illuminate\Broadcasting\BroadcastException;

/**
 * Petit outil commun à nos événements temps réel.
 *
 * Nos événements implémentent ShouldBroadcastNow : ils partent vers Reverb
 * PENDANT la requête HTTP (pas besoin de lancer un worker de file d'attente).
 * Si Reverb est éteint, on note l'erreur dans les logs au lieu de faire planter
 * la requête : le tir est déjà enregistré en base, l'autre joueur le verra
 * en rechargeant sa page.
 */
trait DiffusionSansErreur
{
    /** Crée l'événement et l'envoie à tous les abonnés du canal. */
    public static function diffuser(mixed ...$arguments): void
    {
        self::envoyer(new static(...$arguments));
    }

    /**
     * Pareil, SAUF au navigateur qui a fait la requête (en-tête X-Socket-ID) :
     * lui a déjà le résultat dans la réponse HTTP, il ne doit pas animer deux fois.
     */
    public static function diffuserAuxAutres(mixed ...$arguments): void
    {
        $evenement = new static(...$arguments);
        $evenement->dontBroadcastToCurrentUser();
        self::envoyer($evenement);
    }

    private static function envoyer(object $evenement): void
    {
        try {
            event($evenement);
        } catch (BroadcastException $e) {
            report($e);
        }
    }
}
