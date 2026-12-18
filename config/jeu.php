<?php

/*
 * Réglages du jeu : chronos (tour, placement) et gestion des déconnexions.
 * Les valeurs peuvent être changées dans le .env (utile pour les tests de bout en bout,
 * où l'on raccourcit les délais pour ne pas attendre une minute).
 */
return [

    'chrono' => [
        // Durée normale d'un tour en ligne (secondes)
        'duree_tour' => (int) env('JEU_DUREE_TOUR', 30),
        // Durée d'un tour sous l'effet de la série « Pression »
        'duree_tour_reduite' => (int) env('JEU_DUREE_TOUR_REDUITE', 10),
        // Temps laissé pour placer sa flotte en ligne (secondes). Ensuite : placement automatique.
        'duree_placement' => (int) env('JEU_DUREE_PLACEMENT', 90),
    ],

    'deconnexion' => [
        // Le navigateur envoie un « signe de vie » toutes les N secondes
        'intervalle_presence' => (int) env('JEU_INTERVALLE_PRESENCE', 15),
        // Sans signe de vie depuis plus de N secondes : joueur déconnecté
        'delai_inactivite' => (int) env('JEU_DELAI_INACTIVITE', 60),
        // Page fermée (départ signalé par le navigateur) : N secondes pour revenir (rechargement)
        'grace_depart' => (int) env('JEU_GRACE_DEPART', 10),
        // ... ou s'il a laissé passer N tours d'affilée
        'tours_manques_max' => (int) env('JEU_TOURS_MANQUES_MAX', 3),
        // Liste d'amis : « en ligne » si une page a été chargée il y a moins de N secondes
        'delai_en_ligne' => (int) env('JEU_DELAI_EN_LIGNE', 120),
        // Partie en cours dont TOUS les humains sont partis depuis plus de N secondes :
        // la commande planifiée la termine SANS VAINQUEUR (partie abandonnée)
        'delai_abandon' => (int) env('JEU_DELAI_ABANDON', 300),
    ],

];
