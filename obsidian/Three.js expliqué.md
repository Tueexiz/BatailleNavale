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
4. Chaque case a un `userData = { grille, x, y }`, ce qui donne directement les coordonnées

## Notre découpage (`resources/js/jeu/`)
| Fichier | Rôle |
|---|---|
| `Scene3D.js` | **Affichage seulement** : grilles, bateaux, caisses, souris → case |
| `reglesPlacement.js` | **Règles seulement**, sans 3D : cases d'un bateau, dépassement, superposition |
| `placement.js` | **Chef d'orchestre** : composant Alpine qui relie les boutons, les règles et la 3D |

Pourquoi séparer ? On peut expliquer et tester les règles sans parler de 3D, et le serveur refera les mêmes vérifications (**on ne fait jamais confiance au navigateur**).

## Détails utiles
- Un bateau = un `Group` avec une coque et un pont (2 `BoxGeometry`). Vertical = `rotation.y = 90°`
- Effet de houle : `position.y = 0.25 + sin(temps) × 0.04`
- La scène est gardée **hors** de l'état Alpine (sinon Alpine rendrait réactifs des milliers d'objets 3D, ce qui est lent)
- `THREE.Timer` remplace `THREE.Clock` (déprécié dans Three r187)
