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
- **Group** : regroupe des meshes pour les déplacer ensemble (une grille = 1 groupe : cases, navires, caisses)
- **Boucle d'animation** : `renderer.setAnimationLoop(fn)` appelle `fn` environ 60 fois par seconde, et on redessine à chaque fois
- **OrbitControls** : tourner / zoomer à la souris

## Comment on sait sur quelle case on clique ? → le Raycaster
1. On convertit la position de la souris en coordonnées de -1 à +1
2. `raycaster.setFromCamera(souris, camera)` lance un **rayon** depuis la caméra à travers la souris
3. On cherche le **point** où le rayon touche l'eau, en tenant compte de la hauteur des vagues (`pointSurLEau()`)
4. Une case mesure 1 unité : on **arrondit** le point, et on a la colonne et la ligne

## Le glisser-déposer du placement
1. **J'appuie** : `attraper()` retient le navire et la case par laquelle je le tiens (`prise`).
2. **Je bouge** : `Scene3D.caseProche()` lance un rayon sur la surface de l'eau et donne la case la plus proche. `debutDuNavire()` garde le navire entier dans la grille. `placementValide()` décide de la couleur : blanc = libre, rose = pris.
3. **Je lâche** : place libre, il est posé ; place prise, il revient où il était ; hors de la grille, il est retiré.

- Un simple clic (moins de 6 pixels de mouvement) sur un navire posé le fait **tourner** (`pivoter()`).
- L'appui est écouté en phase de **capture** : on passe avant `OrbitControls`, sinon la caméra tournerait en même temps.
- Le navire glisse en douceur : à chaque image il parcourt une part du chemin restant (`lerp`).
- Le serveur **revérifie tout** à la validation : ces couleurs ne sont qu'une aide.

## La grille est peinte dans la mer (marche de 10×10 à 40×40)
- Un `Mesh` par case ferait 3 200 objets en 16v16 : 3 200 demandes de dessin (« draw calls ») par image, trop lent.
- Ici, **aucun objet par case** : c'est la mer qui porte les deux grilles. La couleur des cases est dans une petite image de N×N pixels (`DataTexture`) : **1 pixel = 1 case**. Colorer une case = changer un pixel.
- Le **shader** de la mer (programme qui tourne sur la carte graphique) lit ce pixel et trace les lignes : la grille est peinte **dans l'eau**, elle suit donc les vagues.
- Les pions (raté, touché…) sont des `InstancedMesh` : la même forme dessinée N fois en **un** appel.
- Mesure (avant la mer à vagues) sur une RTX 3070 Ti, en 16v16 avec 80 navires : **2,9 ms** par image (il faut moins de 16 ms pour 60 images/s).

## Les navires : de Blender au navigateur
1. `scripts/blender/flotte.py` : chaque navire est **construit par du code Python** dans Blender (coque, tourelles, équipage), façon film d'animation. `tout.sh` les refait tous.
2. Export en **.glb** (le format 3D du web), compressé avec **Draco**, dans `public/modeles/`
3. `GLTFLoader` + `DRACOLoader` le chargent dans Three.js
- Le fichier n'est téléchargé qu'**une fois**, puis **cloné** : les copies partagent la même géométrie.
- Grandes parties (plus de 14 cases) : modèles `-leger`, sans ombres.
- Les pièces nommées `Tourelle_…` et `Radar_…` sont retrouvées par leur nom et tournent.

## La mer (`Mer.js`)
- Un grand plan dont un **shader** déplace les points : 4 vagues ajoutées, puis le reflet du ciel et du soleil, l'écume autour des navires.
- **La même formule existe deux fois** : dans le shader (dessiner l'eau) et en JavaScript (`hauteurEau(x, z, temps)`). C'est ce qui permet aux navires de flotter vraiment : on lit la hauteur de l'eau à l'avant, à l'arrière et sur les côtés, et on incline le navire pareil.
- Le ciel sert aussi d'éclairage (`PMREMGenerator`) : le métal des navires reflète le ciel.

## L'accueil : le titre planté dans la mer (`FlotteEnMer.js`, `Lettres.js`)
- Les lettres viennent d'une **police** : `TTFLoader` lit le fichier, `TextGeometry` lui donne de l'épaisseur.
- Survoler un mode (souris ou clavier) fait couler le mot et surgir le nouveau. **GSAP** anime la hauteur des lettres et les 6 nombres de la caméra (où elle est, ce qu'elle regarde).
- « Jouer » : les lettres coulent, la caméra décolle, puis on change de page.
- Même scène pour la connexion, la victoire et la défaite (`coulee: true` : épaves en feu).
- `resources/js/interface/fondMer.js` relie la scène aux pages. Three.js n'est téléchargé que sur les pages qui en ont besoin (`import()`). Sans 3D, on voit le fond bleu pastel et tout le menu marche.

## Boutique et règles (`vitrine()` dans `fondMer.js`)
- Même scène que l'accueil. Chaque chapitre a un mot et une vue de caméra ; le composant Blade `<x-vitrine>` fait le menu.
- Le chapitre est noté dans l'adresse (`/boutique#arme-2`) : après un achat, on revient au même endroit.

## Une caméra sans saccade (`Scene3D.js`, `Flotte3D.js`)
- La souris déplace un **guide** invisible, limité tout de suite ; la vraie caméra le suit en douceur. Avant, l'élan s'accumulait contre la limite du bas et il fallait l'annuler avant de remonter.
- La part de chemin parcourue dépend du temps écoulé : `1 - exp(-delta × 18)`. Même douceur à 60 ou 320 images par seconde.
- Three.js n'envoie un objet à la carte graphique que la première fois qu'on le **voit**. Les navires sont donc dessinés une fois hors de l'écran, dès leur chargement.

## Les cinématiques (`chargement.js`, `anime/Cinematique.js`)
1. **Affiche** : construire la scène bloque la page jusqu'à 0,8 s. On montre donc une image fixe, la première image du film.
2. **Film** : quand les images redeviennent régulières (`stable()`), l'affiche se fond dans la vraie scène. Une seule horloge `t` place le navire, la caméra et les lettres.
3. **Jeu** : la caméra vole jusqu'à la grille et le joueur prend la main.

- Les affiches se refont avec `scripts/affiches.js`. Pour revoir un film : `?cinematique=1` dans l'adresse.

## La météo au hasard (`anime/ciel.js`)
- Le tirage est calculé à partir du **numéro de la partie** : tous les joueurs voient le même ciel, et il ne change pas si on recharge.
- Jour 1 fois sur 2, sinon coucher de soleil ou tempête. Pour essayer : `?meteo=tempete`.

## Notre découpage (`resources/js/jeu/`)
| Fichier | Rôle |
|---|---|
| `Scene3D.js` | **Affichage seulement** : grilles, caméra, souris → case, objets posés |
| `Mer.js` | Ciel, mer, grilles peintes dans l'eau, lumière d'ambiance |
| `Lettres.js` | Le mot géant en 3D planté dans la mer |
| `FlotteEnMer.js` | Décor de l'accueil, de la connexion et des écrans de fin (rien à cliquer) |
| `Flotte3D.js` | Chargement des navires, houle, radars, naufrage |
| `Effets3D.js` | Déroulé des animations, ondes sur l'eau, étincelles (particules) |
| `anime/EffetsAnime.js` | Effets en volume : obus, gerbes, explosions, une animation par arme |
| `anime/Bouffees.js` | Les bouffées de feu, de fumée et d'eau : une seule forme dessinée des centaines de fois (InstancedMesh) |
| `anime/Vie.js` | Mouettes, dauphins, avion, fumée des cheminées |
| `anime/Plateau.js` | La vignette qui filme le canon, et la caméra cinéma |
| `anime/Cinematique.js` | Les deux films : la cale de lancement et l'entrée au combat |
| `anime/Embruns.js` | L'eau projetée, en gouttes et en brume (particules) |
| `anime/Ambiance.js`, `anime/ciel.js` | Couleurs, pluie et éclairs de chaque météo ; tirage au hasard |
| `anime/Sons.js` | Lecteur de sons (Web Audio) : à gauche ou à droite selon la place à l'écran |
| `chargement.js` | Affiche d'attente, puis film, puis jeu |
| `modeles.js` | Quel fichier pour quel navire (sans Three.js, utilisable par l'interface) |
| `reglesPlacement.js` | **Règles seulement**, sans 3D : cases d'un bateau, dépassement, superposition |
| `placement.js` | **Chef d'orchestre** du placement : relie les boutons, les règles et la 3D |
| `partie.js` | **Chef d'orchestre** de la bataille : envoie le tir, anime les événements, redessine depuis l'état ; en ligne, écoute aussi les tirs des autres (→ [[Salon et multijoueur]]) |
| `attente.js` | Écran d'attente en ligne : se débloque quand tout le monde a placé |

Pourquoi séparer ? On peut expliquer et tester les règles sans parler de 3D, et le serveur refera les mêmes vérifications (**on ne fait jamais confiance au navigateur**).

## Détails utiles
- Vertical = `rotation.y = 90°`. Houle : le navire lit la hauteur de l'eau sous lui (`hauteurEau()`).
- **Naufrage** : pendant 4,5 s, le navire noircit, se couche et s'enfonce ; l'épave reste visible.
- **Obus** : trajectoire en cloche, puis gerbe (raté) ou explosion (touché).
- La scène est gardée **hors** de l'état Alpine (sinon Alpine rendrait réactifs des milliers d'objets 3D, ce qui est lent).
- **Coordonnées A–J / 1–10** : des `Sprite` (toujours face à la caméra) avec une texture dessinée dans un `<canvas>`. Après Z : `nomColonne(26) = "AA"` (même règle côté PHP : `Placement::nomColonne`).
- **Cadrage automatique** : on cherche par **dichotomie** la distance de caméra la plus courte où la grille tient dans la zone libre, entre les panneaux.
- **Qualité automatique** : sous 32 images/s, on baisse la résolution, puis on coupe les ombres.
- **Accessibilité** : si le système demande moins d'animations (`prefers-reduced-motion`), la houle et la mer s'arrêtent.
- `THREE.Timer` remplace `THREE.Clock` (déprécié dans Three r187)
