---
tags: [bataille-navale, bdd, merise]
---
# MCD : base de données

Retour : [[00 - Accueil]]

- Diagramme draw.io : `docs/MCD.drawio` (à ouvrir sur app.diagrams.net)
- Version détaillée avec le MLD : `docs/MCD.md`

## Les 11 entités
- **Catalogue** (données fixes, remplies par les seeders) : `TYPE_BATEAU`, `ARME`, `SERIE`
- **Joueur et possessions** : `JOUEUR`, `EXEMPLAIRE_ARME`
- **Social** : `SALON` (+ amitié = association réflexive sur JOUEUR)
- **Partie** : `PARTIE`, `PARTICIPANT`, `NAVIRE`, `CAISSE`, `TIR`

## Les idées clés à savoir expliquer
1. **PARTICIPANT ≠ JOUEUR** : un joueur fait plein de parties. PARTICIPANT = « ce joueur dans cette partie » (son équipe, ses stats du match). JOUER est en **0,1** : un participant sans joueur, **c'est l'IA**.
2. **EXEMPLAIRE_ARME** : une ligne par achat. EQUIPER en **0,1** = un exemplaire sur un seul bateau à la fois. Pour 2 bateaux, il faut 2 exemplaires, donc 2 lignes.
3. **COMPATIBLE en 0,1** : une arme sans type de bateau = **arme universelle**.
4. **ETRE_AMI** : association **réflexive** (JOUEUR ↔ JOUEUR) avec demandeur / receveur et un statut (en_attente / acceptee).
5. **equipe_cible** sur TIR et CAISSE : en équipe, chaque équipe a **une grande grille commune**. En 1v1, une équipe = un joueur, donc le même modèle marche partout.
6. **Pas de table NIVEAU** : la courbe d'XP est une formule, `XP pour passer au niveau suivant = 100 × niveau^1,5`.

## Passage MCD → MLD
- 1,1 ↔ 0,n → **clé étrangère** côté 1,1
- 0,1 → clé étrangère **nullable**
- n,n → **table de liaison** (`amities`, `membres_salon`, `series_declenchees`)
- JOUEUR → table `users` (celle qu'attend l'auth Laravel)

## Où c'est dans le code
- Migrations : `database/migrations/2026_12_16_*`
- Modèles : `app/Models/` (chaque relation Eloquent = une association du MCD, commentée)
- Données : `database/seeders/CatalogueSeeder.php`
