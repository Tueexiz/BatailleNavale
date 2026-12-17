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

## Branches en cours
| Branche | PR | Contenu |
|---|---|---|
| `feature/mcd` | #1 | MCD draw.io + MLD |
| `feature/socle-laravel` | #2 | Laravel, auth, modèles, Reverb, placement 3D, notes Obsidian |
| `feature/partie-ia` | #3 | Moteur de jeu, IA, bataille 3D, victoire/défaite (part de `feature/socle-laravel`) |
| `feature/multijoueur` | (à ouvrir) | Salon (06), 1v1 en ligne avec Reverb, mode équipes 2v2 → 16v16 (part de `feature/partie-ia`) |
| `feature/boutique-inventaire` | (en cours) | Boutique, profil, inventaire, amis (autre branche, en parallèle) |
