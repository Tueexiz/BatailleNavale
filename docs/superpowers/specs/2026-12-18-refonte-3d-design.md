# Refonte visuelle et 3D de Bataille Navale

Validé par Robin le 2026-12-18.

## But
Impressionner le professeur de développement et offrir aux joueurs une expérience visuelle et de jeu exceptionnelle : rendu 3D réaliste, animations soignées, interface comprise sans explication.

## Ce qui ne change pas
- Les règles et le serveur PHP : le serveur décide de tout, le navigateur affiche.
- Laravel, Blade, Alpine, Tailwind, Three.js. Les 146 tests restent verts.
- Le code reste commenté en français et explicable à l'oral.

## Approches étudiées pour les navires
| Approche | Résultat |
|---|---|
| Modèles générés par IA (Higgsfield) | Choisie d'abord, puis écartée : 15 crédits minimum, 5,4 disponibles |
| Modèles gratuits (Sketchfab) | Styles inégaux, auteurs à citer |
| **Blender, par script Python** | **Retenue** : gratuite, tourelles et radars animables, taille exacte en cases |

## Navires
- Porte-avions 5 cases, cuirassé 4, croiseur 3, sous-marin 3, torpilleur 2.
- Un script par navire dans `scripts/blender/`, export dans `public/modeles/*.glb`.
- Longueur selon X, hauteur selon Y dans Three.js, origine au centre, ligne de flottaison à 0, 1 unité = 1 case.
- Pièces mobiles séparées : `Tourelle_*`, `Radar_*`.
- Le cuirassé est montré à Robin avant de faire les autres.

## Écrans
- **Accueil** : flotte en mer plein écran, bouton « Jouer », puis choix IA, en ligne ou équipe.
- **Placement** : glisser-déposer, zone verte ou rouge selon la place.
- **Bataille** : grille ennemie au centre pendant mon tour, caméra sur ma flotte quand l'adversaire tire. Obus, gerbe d'eau, explosion, fumée, naufrage. « À toi de tirer » en grand, navires ennemis restants, 3 bulles d'aide à la première partie.
- **Autres pages** : même style, animations GSAP.

## Contraintes
- Qualité 3D réduite automatiquement si le jeu rame ; grille 40×40 (16v16) toujours jouable.
- `prefers-reduced-motion` respecté.
- Branche `feature/refonte-3d`, aucun envoi sur GitHub sans accord.

## Ordre
1. Cuirassé, validation du rendu. 2. Les 4 autres navires. 3. Mer et bataille. 4. Placement. 5. Accueil et autres pages. 6. Tests et notes d'oral.
