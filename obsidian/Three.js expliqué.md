---
tags: [bataille-navale, threejs, oral]
---
# Three.js expliqué

Retour : [[00 - Accueil]]

## Les 4 briques (à savoir par cœur)
1. **Scene** : le monde qui contient tous les objets
2. **Camera** (`PerspectiveCamera`) : l'œil. On règle sa position et son angle de vue
3. **Renderer** (`WebGLRenderer`) : dessine la scène dans un `<canvas>` HTML
4. **Mesh** = **géométrie** (la forme, ex. `BoxGeometry`) + **matériau** (l'aspect, ex. `MeshStandardMaterial`)

Plus :
- **Lumières** : `AmbientLight` (douce, partout) + `DirectionalLight` (comme le soleil). Sans lumière, un `MeshStandardMaterial` est noir
- **Group** : regroupe des meshes pour les déplacer ensemble (une grille = 1 groupe de 100 cases)
- **Boucle d'animation** : `renderer.setAnimationLoop(fn)` appelle `fn` environ 60 fois par seconde, et on redessine à chaque fois
- **OrbitControls** : tourner / zoomer à la souris

## Comment on sait sur quelle case on clique ? → le Raycaster
1. On convertit la position de la souris en coordonnées de -1 à +1
2. `raycaster.setFromCamera(souris, camera)` lance un **rayon** depuis la caméra à travers la souris
3. `raycaster.intersectObjects(cases)` renvoie les objets traversés, du plus proche au plus loin
4. Les cases d'une grille sont un seul `InstancedMesh` (voir plus bas) : le rayon renvoie le **numéro de l'instance** touchée (`instanceId`), et `x = numéro % taille`, `y = numéro / taille` (arrondi en dessous)

## Grandes grilles (16v16 = 40×40) → `InstancedMesh`
- Avant : **un `Mesh` par case**. En 1v1, 2 × 100 = 200 objets, ça passe. En 16v16, 2 × 1600 = **3 200 objets**, donc 3 200 « draw calls » (demandes de dessin à la carte graphique) à chaque image : trop lent.
- Maintenant : **un seul `InstancedMesh` par grille** = la même boîte dessinée 1 600 fois en **un seul** appel. Chaque instance a sa matrice (position, `setMatrixAt`) et sa couleur (`setColorAt`, puis `instanceColor.needsUpdate = true`).
- Le matériau est **blanc** : la couleur de l'instance est multipliée par celle du matériau.
- Les marqueurs de tir **partagent** leurs formes et matériaux (créés une seule fois) au lieu d'en créer un par tir.
- Colonnes au-delà de Z : `nomColonne(26) = "AA"` (même règle côté PHP : `Placement::nomColonne`).
- Le **brouillard** et la taille de l'océan suivent la taille de la grille, sinon une grille 40×40 disparaissait dans la brume.
- Mesure (Chromium sans carte graphique, rendu logiciel) : ~8 images/s en 40×40, c'est le pire cas ; sur un vrai PC avec GPU c'est fluide.

## Notre découpage (`resources/js/jeu/`)
| Fichier | Rôle |
|---|---|
| `Scene3D.js` | **Affichage seulement** : grilles, bateaux, caisses, souris → case |
| `reglesPlacement.js` | **Règles seulement**, sans 3D : cases d'un bateau, dépassement, superposition |
| `placement.js` | **Chef d'orchestre** du placement : composant Alpine qui relie les boutons, les règles et la 3D |
| `partie.js` | **Chef d'orchestre** de la bataille : envoie le tir, anime les événements, redessine depuis l'état ; en ligne, écoute aussi les tirs des autres (→ [[Salon et multijoueur]]) |
| `attente.js` | Écran d'attente en ligne : se débloque quand tout le monde a placé |

Pourquoi séparer ? On peut expliquer et tester les règles sans parler de 3D, et le serveur refera les mêmes vérifications (**on ne fait jamais confiance au navigateur**).

## Détails utiles
- Un bateau = un `Group` avec une coque et un pont (2 `BoxGeometry`). Vertical = `rotation.y = 90°`
- Effet de houle : `position.y = 0.25 + sin(temps) × 0.04`
- La scène est gardée **hors** de l'état Alpine (sinon Alpine rendrait réactifs des milliers d'objets 3D, ce qui est lent)
- **Marqueurs** de tir : petit cylindre blanc (raté), sphère rouge (touché), cylindre doré (caisse), anneau (case révélée)
- **Impact** : une sphère qui grossit et devient transparente en 0,7 s (gérée dans la boucle d'animation)
- **Coordonnées A–J / 1–10** : des `Sprite` (toujours face à la caméra) avec une texture dessinée dans un `<canvas>`
- **Cadrage automatique** : à chaque redimensionnement, on calcule la distance de la caméra pour que les 2 grilles tiennent, avec l'angle de vue (`tan(angle / 2) = demi-largeur / distance`). Vérifié de 10×10 à 40×40 (marge ×1,1 pour la perspective)
- **Navires des coéquipiers** (mode équipe) : même forme, couleur bleue (`COULEURS.navireAllie`)
- `THREE.Timer` remplace `THREE.Clock` (déprécié dans Three r187)
