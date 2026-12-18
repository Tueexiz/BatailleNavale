---
tags: [bataille-navale, index]
---
# Bataille Navale : carte du projet

Projet : application web de Bataille Navale avec progression, armurerie, séries de tirs et mode équipe jusqu'au 16v16.

## Notes
- [[Cahier des charges]] : ce qu'on doit livrer
- [[Choix techniques]] : pourquoi Laravel, Three.js, Blade + Alpine, MySQL
- [[MCD]] : base de données (Merise) et passage au MLD
- [[Boutique, inventaire et amis]] : achat d'armes, équipement, système d'amis
- [[Moteur de jeu et IA]] : comment une partie fonctionne côté serveur, l'IA
- [[Three.js expliqué]] : comment marche la 3D, pour pouvoir la réexpliquer
- [[Temps réel avec Reverb]] : comment un tir arrive chez l'adversaire
- [[Salon et multijoueur]] : salon, 1v1 en ligne, équipes jusqu'au 16v16, événements et canaux
- [[Chrono et déconnexion]] : chrono de tour, heartbeat, forfait, brouillage contre un humain
- [[Architecture du code]] : où se trouve quoi
- [[Branches Git]]
- [[Règle des caisses]] : décision sur qui ramasse les caisses
- [[Questions ouvertes]]
- [[Journal de bord]]

## Avancement des 10 maquettes
| # | Écran | État |
|---|---|---|
| 01 | Connexion | ✅ fait |
| 02 | Inscription | ✅ fait |
| 03 | Accueil | ✅ fait (amis en lecture seule) |
| 04 | Boutique | ✅ fait → [[Boutique, inventaire et amis]] |
| 05 | Profil / Inventaire / Amis | ✅ fait → [[Boutique, inventaire et amis]] |
| 06 | Salon multijoueur | ✅ fait (code, équipes, prêt, IA, invitation par pseudo) → [[Salon et multijoueur]] |
| 07 | Placement bateaux & caisses | ✅ fait (envoyé et revérifié par le serveur) |
| 08 | En jeu | ✅ fait contre l'IA, en 1v1 en ligne et en équipes |
| 09 | Victoire | ✅ fait (IA, joueur, équipe, abandon) |
| 10 | Défaite | ✅ fait (IA, joueur, équipe, abandon) |
