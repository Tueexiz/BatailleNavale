---
tags: [bataille-navale, technique]
---
# Choix techniques

Retour : [[00 - Accueil]]

| Besoin | Choix | Pourquoi (à dire à l'oral) |
|---|---|---|
| Backend | Laravel 11 | Imposé |
| Temps réel | Reverb + Echo | Imposé. Serveur WebSocket officiel de Laravel |
| Pages (login, boutique…) | **Blade + Alpine.js + Tailwind** | Templates Laravel classiques, rendus côté serveur. Alpine ajoute un peu d'interactivité directement dans le HTML (`x-data`, `@click`). Pas de SPA à expliquer |
| Auth | **Laravel Breeze** (Blade) | Kit officiel : login, inscription, mot de passe oublié, profil déjà faits |
| 3D | **Three.js** | La lib 3D web la plus utilisée et la plus documentée. On ne s'en sert que pour les grilles → [[Three.js expliqué]] |
| BDD | **MySQL** | Classique, compatible phpMyAdmin. SQLite possible en local, il suffit de changer `.env` |

## Alternatives écartées
- **Babylon.js** : moteur plus complet (physique…), mais plus lourd. Inutile pour des grilles
- **TresJS / React Three Fiber** : il faudrait maîtriser Vue/React **en plus** de Three.js
- **Inertia + Vue** : plus moderne, mais une couche de plus à expliquer

## Points d'attention
- Laravel 11 n'a plus de correctifs de sécurité (35 alertes `composer audit` sur `laravel/framework`). OK pour un projet d'école, à signaler si on demande « pourquoi pas Laravel 12 » → réponse : imposé par le cahier des charges
- Three.js pèse environ 550 ko : on le charge en `import()` dynamique, seulement sur les pages de jeu
