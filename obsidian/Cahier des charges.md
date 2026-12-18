---
tags: [bataille-navale, specs]
---
# Cahier des charges (résumé)

Retour : [[00 - Accueil]]

## Imposé
- **Laravel 11** pour le backend (routes, auth, validation des tours et des tirs)
- **Laravel Reverb + Laravel Echo** pour le temps réel (ex. événement `TirEffectue`) → [[Temps réel avec Reverb]]
- Le reste est libre : front, BDD, charte graphique → [[Choix techniques]]

## Phase 1 : 1v1
- 1v1 contre un joueur (temps réel) ou contre l'IA
- 5 navires : Porte-avions (5), Cuirassé (4), Croiseur (3), Sous-marin (3), Torpilleur (2), grille 10×10
- **Caisses** posées sur la grille adverse → tirer dessus = monnaie + XP
- Tirs bloqués tant que le placement n'est pas validé ; états de case : eau, navire, raté, touché, coulé, caisse
- **XP / niveaux** : courbe progressive
- **Boutique** : armes débloquées par niveau, achetées avec la monnaie
- Armes universelles ou propres à un type de bateau ; **un exemplaire = un seul bateau** (en racheter un pour un 2e bateau)
- **Recharge** : X tirs normaux puis l'arme se déclenche automatiquement
- **Séries de tirs** (type Black Ops 2) : X touches d'affilée → bonus (radar, tir multiple) ou malus pour l'adversaire (brouillage, chrono réduit)

## Phase 2 : équipes et social
- 2v2 → 16v16 (32 joueurs), la grille s'agrandit avec le nombre de joueurs
- Salon d'avant-partie : joueurs par équipe, niveaux, Prêt / En attente, l'hôte lance
- Amis : ajout, suppression, statut (en ligne / en partie / en salon), inviter, rejoindre en un clic

## Les 10 maquettes
Voir le tableau d'avancement dans [[00 - Accueil]].
