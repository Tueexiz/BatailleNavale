---
tags: [bataille-navale, regles, decision]
---
# Règle des caisses (décision)

Retour : [[00 - Accueil]] · [[Questions ouvertes]]

## Décision (2026-12-17)
**Les caisses que je pose sur la grille adverse sont pour moi.** Je les ramasse en tirant dessus.

## Pourquoi (à dire à l'oral)
- En bataille navale, **on ne tire que sur la grille adverse**. La seule personne qui peut tirer sur une caisse posée chez l'adversaire, c'est donc moi (ou mon équipe).
- C'est la lecture **littérale** du cahier des charges : « chaque joueur place des caisses sur la grille adverse. Lorsqu'un joueur tire sur une case contenant une caisse, il remporte… »

## Détails de la règle
- L'adversaire **ne voit pas** les caisses posées sur sa grille.
- Le tir reste un tir normal : navire touché + caisse ramassée si les deux sont sur la même case. Le résultat enregistré reste `touche` / `coule`, et la caisse est marquée récupérée.
- Sur une case d'eau avec une caisse, le résultat est `caisse` (au lieu de `rate`) et **la série de tirs n'est pas cassée**. Sinon, poser une caisse serait un piège pour soi-même.
- En équipe : n'importe quel coéquipier qui tire dessus la ramasse (le `tireur` est enregistré dans `caisses.recupere_par_id`).
- 3 caisses par joueur (constante `NB_CAISSES`).

## Intérêt stratégique
Les caisses récompensent un **plan de tir** : je les mets là où je compte tirer de toute façon (quadrillage en damier, coins…). Ça pousse à explorer la grille au lieu de tirer au hasard.

## Dans la base ([[MCD]])
- `caisses.participant_id` = le poseur (POSER)
- `caisses.equipe_cible` = la grille adverse où elle est posée
- `caisses.recupere_par_id` = le participant qui a tiré dessus (RECUPERER, 0,1) : null tant qu'elle n'est pas ramassée
