---
tags: [bataille-navale, git]
---
# Branches Git

Retour : [[00 - Accueil]]

Convention :
- `main` : stable, on ne code pas directement dessus
- `feature/<sujet>` : une fonctionnalité (`feature/boutique`, `feature/salon`…)
- `fix/<sujet>` : une correction

Une branche → une Pull Request → relecture → merge dans `main`.

## Branches
Les PR **#1 à #6 sont fusionnées dans `main`**. La branche en cours est `feature/finitions` (#7).

| Branche | PR | Contenu |
|---|---|---|
| `feature/mcd` | #1 | MCD draw.io + MLD |
| `feature/socle-laravel` | #2 | Laravel, auth, modèles, Reverb, placement 3D, notes Obsidian |
| `feature/partie-ia` | #3 | Moteur de jeu, IA, bataille 3D, victoire/défaite (part de `feature/socle-laravel`) |
| `feature/boutique-inventaire` | #4 | Boutique (04), profil, inventaire et amis (05) (part de `feature/partie-ia`) |
| `feature/multijoueur` | #5 | Salon (06), 1v1 en ligne avec Reverb, mode équipes 2v2 → 16v16 (part de `feature/boutique-inventaire`) |
| `feature/chrono-deconnexion` | #6 | Chrono de tour, déconnexion et forfait, présence, brouillage contre un humain (part de `feature/multijoueur`) |
| `feature/finitions` | #7 | Finitions : chrono de placement, partie abandonnée, mise en veille, révélations partagées, brouillage complet, salon privé, invitation d'amis, robustesse, CI, seeder de démo, README, préparation de l'oral (part de `main`) |
