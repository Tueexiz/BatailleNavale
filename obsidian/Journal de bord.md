---
tags: [bataille-navale, journal]
---
# Journal de bord

Retour : [[00 - Accueil]]

## 2026-12-16
**Décisions** : Three.js pour la 3D, Blade + Alpine pour les pages, MySQL, MCD en draw.io → [[Choix techniques]]

**Fait**
- MCD Merise (11 entités, 19 associations) + MLD → [[MCD]]
- Projet Laravel 11 + Breeze (Blade) ; connexion par pseudo ou email
- Migrations et modèles Eloquent ; seeders (5 bateaux, 7 armes, 4 séries)
- Reverb + Echo installés → [[Temps réel avec Reverb]]
- Thème naval sombre ; pages connexion, inscription, accueil, règles
- Prototype 3D du placement : bateaux sur sa grille (R pour tourner, aperçu vert/rouge), caisses sur la grille ennemie, bouton aléatoire → [[Three.js expliqué]]
- 30 tests automatiques OK
- Correctif : les tests utilisent une base SQLite en mémoire (avant, ils vidaient la base de dev)

**Prochaines étapes**
1. Envoyer le placement au serveur et créer une partie contre l'IA
2. Maquette 08 : la partie (tirs, tours, états des cases)
3. Boutique (04) et inventaire (05)
4. Événement `TirEffectue` pour le 1v1 en ligne

## 2026-12-17
- **Décision** : les caisses posées sur la grille adverse sont ramassées par celui qui les a posées (seul à tirer sur cette grille) → [[Règle des caisses]]
- Page Règles et écran de placement mis à jour

### Partie contre l'IA (2026-12-17)
- Moteur de jeu côté serveur (`app/Jeu/`) → [[Moteur de jeu et IA]]
- IA « chasse / cible » ; elle a battu mon script de test qui tirait dans l'ordre (17 touches, 5 navires coulés)
- Bataille 3D (maquette 08) : marqueurs, impacts, coordonnées, jauge de série, compteurs d'armes, journal
- Victoire (09) et défaite (10) avec bilan, butin, caisses et progression de niveau
- Compte test `Amiral` : 3 armes équipées (Salve en croix, Sonar, Bordée) pour voir les armes en action
- Corrigé : précision à 106 % (une arme touche plusieurs cases) → chaque case visée compte comme un tir
- Corrigé : cadrage de la caméra calculé automatiquement selon la taille de l'écran
- 43 tests OK

**Prochaines étapes**
1. Boutique (04) et inventaire / équipement (05)
2. 1v1 en ligne avec Reverb (`TirEffectue`)
3. Salon et amis

### Boutique, inventaire et amis (2026-12-17)
- Boutique (04) : catalogue en cartes, états verrouillée / trop chère / achetable, filtres Alpine, achat en transaction avec `lockForUpdate` → [[Boutique, inventaire et amis]]
- Profil (05) en 3 onglets : statistiques et historique, inventaire (équiper / déséquiper), amis (demande, acceptation, refus, annulation, retrait)
- Règles vérifiées côté serveur : niveau, monnaie, bateau compatible, exemplaire appartenant au joueur ; une demande croisée est acceptée directement
- Navigation : liens Boutique et Profil ; « Paramètres du compte » garde la page Breeze
- 62 tests OK (19 nouveaux)

**Prochaines étapes**
1. 1v1 en ligne avec Reverb (`TirEffectue`), salon (06)
2. Présence des amis en temps réel
