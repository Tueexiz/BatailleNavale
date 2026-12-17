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
