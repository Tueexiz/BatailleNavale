/**
 * Scene3D : tout ce qui concerne l'AFFICHAGE 3D avec Three.js.
 * Ce fichier ne connaît pas les règles du jeu : il sait juste dessiner
 * des grilles, des bateaux, des caisses, et dire sur quelle case on clique.
 *
 * Les 4 briques de base de Three.js :
 *   1. la scène    (THREE.Scene)          → le "monde" qui contient les objets
 *   2. la caméra   (PerspectiveCamera)    → l'œil qui regarde la scène
 *   3. le renderer (WebGLRenderer)        → dessine la scène dans un <canvas>
 *   4. les meshes  (Mesh = forme + matériau) → les objets visibles
 *
 * Le reste est découpé en petits fichiers :
 *   Mer.js (ciel, vagues et grilles peintes dans l'eau), Flotte3D.js (navires), Effets3D.js (explosions, fumée).
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { DIRECTION_SOLEIL, Mer, hauteurEau } from './Mer';
import { Navire3D, modelesArrives, poserModele, precharger } from './Flotte3D';
import { fichierNavire } from './modeles';
import { Effets3D } from './Effets3D';
import { AMBIANCES, Tempete } from './anime/Ambiance';
import { sons } from './anime/Sons';
import { Travelling, Vignette, mettreEnJoue } from './anime/Plateau';
import { Vie } from './anime/Vie';
import { Cinematique } from './anime/Cinematique';
import { Fluidite } from './fluidite';

export { AMBIANCES } from './anime/Ambiance';
export { ambianceDe } from './anime/ciel';

export const COULEURS = {
    valide: 0xf3efe6,
    invalide: 0xe6267f,
    caisse: 0xa9d3df,
    rate: 0xf3efe6,
    touche: 0xe6267f,
    brouille: 0x0b2f3d,
};

export const LETTRES = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

/** Nom d'une colonne : 0 → A, 25 → Z, 26 → AA… (en 16v16 la grille fait 40 colonnes). */
export function nomColonne(x) {
    return x < 26 ? LETTRES[x] : LETTRES[Math.floor(x / 26) - 1] + LETTRES[x % 26];
}

/** Le joueur a demandé moins d'animations dans son système (accessibilité) ? */
const CALME = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

/* Couleur de fond d'une case selon ce qu'on en sait : [couleur, opacité]. */
const FONDS = {
    rate: [COULEURS.rate, 0.22],
    touche: [COULEURS.touche, 0.62],
    coule: [0x5e0a32, 0.85],
    caisse: [COULEURS.caisse, 0.5],
    brouille: [COULEURS.brouille, 0.75],
    revele_occupe: [COULEURS.touche, 0.25],
    revele_vide: [COULEURS.valide, 0.2],
};

/* Pions posés sur les cases : formes et matériaux créés UNE fois et partagés. */
const PIONS = {
    rate: { forme: new THREE.SphereGeometry(0.11, 16, 12), matiere: new THREE.MeshStandardMaterial({ color: COULEURS.rate, roughness: 0.4 }), hauteur: 0.05 },
    touche: { forme: new THREE.OctahedronGeometry(0.15), matiere: new THREE.MeshStandardMaterial({ color: COULEURS.touche, emissive: 0xd81b74, emissiveIntensity: 0.9 }), hauteur: 0.5 },
    revele_occupe: { forme: new THREE.TorusGeometry(0.27, 0.035, 8, 32).rotateX(Math.PI / 2), matiere: new THREE.MeshBasicMaterial({ color: COULEURS.touche }), hauteur: 0.05 },
    revele_vide: { forme: new THREE.TorusGeometry(0.2, 0.02, 8, 32).rotateX(Math.PI / 2), matiere: new THREE.MeshBasicMaterial({ color: COULEURS.valide }), hauteur: 0.05 },
};

/**
 * Une grille de N×N cases. C'est un THREE.Group : on la déplace d'un bloc.
 *
 * Les cases ne sont pas des objets : Mer.js les peint dans l'eau. Leur couleur vient
 * d'une minuscule image de N×N pixels : 1 pixel = 1 case. Colorer une case = changer
 * un pixel. Une grille 40×40 (16v16) coûte donc le même prix qu'une grille 10×10.
 */
class Grille3D extends THREE.Group {
    constructor(nom, taille) {
        super();
        this.nom = nom; // 'alliee' ou 'ennemie'
        this.taille = taille;
        this.fonds = new Map(); // "x,y" → type de fond (rate, touche...)
        this.pixels = new Uint8Array(taille * taille * 4);
        this.image = new THREE.DataTexture(this.pixels, taille, taille);
        this.image.colorSpace = THREE.SRGBColorSpace;

        // Pions : un InstancedMesh par type = le même objet dessiné N×N fois en un seul appel
        this.pions = {};
        for (const [type, { forme, matiere }] of Object.entries(PIONS)) {
            const pions = new THREE.InstancedMesh(forme, matiere, taille * taille);
            pions.count = 0;
            pions.frustumCulled = false;
            pions.lieux = []; // les cases de ces pions
            this.pions[type] = pions;
            this.add(pions);
        }
        this.reinitialiserCouleurs();
    }

    peindre(x, y, couleur, opacite) {
        if (x < 0 || y < 0 || x >= this.taille || y >= this.taille) return;
        this.pixels.set([(couleur >> 16) & 255, (couleur >> 8) & 255, couleur & 255, opacite * 255], (y * this.taille + x) * 4);
        this.image.needsUpdate = true; // prévenir Three.js que l'image a changé
    }

    /** Efface l'aperçu de la souris : chaque case reprend la couleur de son état. */
    reinitialiserCouleurs() {
        this.pixels.fill(0);
        this.fonds.forEach((type, cle) => this.peindre(...cle.split(',').map(Number), ...FONDS[type]));
        this.image.needsUpdate = true;
    }

    poserPion(type, x, y) {
        const pions = this.pions[type];
        if (!pions || pions.count >= this.taille * this.taille) return;
        pions.lieux[pions.count++] = [x, y];
    }

    /** À chaque image : les pions montent et descendent avec l'eau. */
    flotter(temps) {
        const matrice = new THREE.Matrix4();
        for (const [type, pions] of Object.entries(this.pions)) {
            for (let i = 0; i < pions.count; i++) {
                const [x, y] = pions.lieux[i];
                const eau = hauteurEau(this.position.x + x, this.position.z + y, temps);
                pions.setMatrixAt(i, matrice.setPosition(x, PIONS[type].hauteur + eau, y));
            }
            if (pions.count) pions.instanceMatrix.needsUpdate = true;
        }
    }

    effacerMarqueurs() {
        this.fonds.clear();
        Object.values(this.pions).forEach((p) => (p.count = 0));
        this.reinitialiserCouleurs();
    }
}

export class Scene3D {
    /**
     * @param {HTMLElement} conteneur  la <div> où placer le canvas
     * @param {number} taille          taille des grilles (10 en 1v1, jusqu'à 40 en 16v16)
     * @param {object} options
     *   vue    : 'ensemble' (les deux grilles), 'alliee' ou 'ennemie'
     *   ecart  : espace entre les deux grilles
     *   plongee : regarder ma grille de plus haut (placement : on voit mieux les cases)
     *   ambiance : 'jour', 'couchant' ou 'tempete'
     *   marges : fonction → { haut, bas, gauche, droite } en pixels, cachés par l'interface
     */
    constructor(conteneur, taille = 10, { vue = 'ensemble', ecart = 3, plongee = false, ambiance = 'jour', marges = () => ({}) } = {}) {
        this.conteneur = conteneur;
        this.taille = taille;
        this.marges = marges;
        this.plongee = plongee;
        this.vue = vue;
        this.leger = taille > 14; // grandes parties : modèles simplifiés, pas d'ombres
        this.navires = { alliee: new Map(), ennemie: new Map() };
        this.caisses = { alliee: [], ennemie: [] };
        this.textes = { alliee: [], ennemie: [] }; // les « ? » du brouillage radar
        this.apercu = ''; // cases surlignées en ce moment

        // 1. La scène
        this.scene = new THREE.Scene();

        // 2. La caméra (sa position est calculée par #cadrer)
        this.camera = new THREE.PerspectiveCamera(38, 1, 0.5, 5000);

        // 3. Le renderer
        this.renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
        this.renderer.toneMapping = THREE.ACESFilmicToneMapping; // lumière façon cinéma
        this.renderer.shadowMap.enabled = !this.leger;
        conteneur.appendChild(this.renderer.domElement);

        // Contrôles souris : tourner autour du plateau (sans passer sous l'eau).
        // La souris déplace un « guide » invisible ; la vraie caméra le suit en douceur (#suivreGuide).
        // L'inertie d'OrbitControls (enableDamping) restait collée à la limite du bas avant de remonter.
        this.guide = this.camera.clone();
        this.controles = new OrbitControls(this.guide, this.renderer.domElement);
        this.controles.enablePan = false;
        this.controles.maxPolarAngle = 1.4;
        this.controles.minDistance = 4;

        this.temps = 4; // l'heure de la mer (figée si le joueur a demandé moins d'animations)
        this.mer = new Mer(this.scene, this.renderer, {
            maxNavires: Math.min(80, taille * 2 + 2),
            portee: Math.max(30, taille * 1.7),
            finesse: taille * 1.6,
        });
        this.effets = new Effets3D(this.scene);
        this.#installerSoleil();
        this.fluidite = new Fluidite(this.renderer, this.soleil, () =>
            this.effets.redimensionner(this.conteneur.clientHeight * this.renderer.getPixelRatio(), this.camera.fov));
        this.habiller(ambiance);
        sons.camera = this.camera;

        // 4. Les deux grilles, côte à côte (alliée à gauche, ennemie à droite)
        this.grilles = { alliee: new Grille3D('alliee', taille), ennemie: new Grille3D('ennemie', taille) };
        this.grilles.alliee.position.set(-ecart / 2 - taille + 0.5, 0, -taille / 2 + 0.5);
        this.grilles.ennemie.position.set(ecart / 2 + 0.5, 0, -taille / 2 + 0.5);
        this.scene.add(this.grilles.alliee, this.grilles.ennemie);
        const { grilles, traits, casesA, casesB } = this.mer.uniforms;
        Object.values(this.grilles).forEach(({ position }, i) => grilles.value[i].set(position.x - 0.5, position.z - 0.5, taille, 1));
        traits.value[0].set('#f3efe6'); // ma grille : blanc cassé
        traits.value[1].set('#ff9ac6'); // grille ennemie : rose clair
        casesA.value = this.grilles.alliee.image;
        casesB.value = this.grilles.ennemie.image;
        this.#ajouterCoordonnees(this.grilles.alliee, '#f3efe6');
        this.#ajouterCoordonnees(this.grilles.ennemie, '#ffc4de');

        this.vignette = new Vignette(conteneur);
        if (!CALME) this.vie = new Vie(this);

        this.#installerSouris();
        this.#redimensionner();
        new ResizeObserver(() => this.#redimensionner()).observe(conteneur);

        // Boucle d'animation : appelée ~60 fois par seconde
        this.horloge = new THREE.Timer();
        this.#surveillerPanne();
        this.renderer.setAnimationLoop((temps) => this.#animer(temps));
    }

    /**
     * Un téléphone peut reprendre la carte graphique au jeu (longue mise en veille, autre application gourmande) :
     * l'écran resterait noir. On recharge la page au retour du joueur ; la partie, elle, est sur le serveur.
     */
    #surveillerPanne() {
        this.renderer.domElement.addEventListener('webglcontextlost', () => {
            if (this.fluidite.partie) return; // c'est nous, en quittant la page
            const derniere = Number(sessionStorage.getItem('panne-3d') ?? 0);
            if (Date.now() - derniere < 60000) return; // pas de rechargement en boucle
            const recharger = () => {
                if (document.hidden) return;
                sessionStorage.setItem('panne-3d', Date.now());
                location.reload();
            };
            document.addEventListener('visibilitychange', recharger);
            recharger();
        });
    }

    #installerSoleil() {
        this.soleil = new THREE.DirectionalLight(0xfff0dc, 3);
        this.soleil.castShadow = true;
        this.soleil.shadow.normalBias = 0.02;
        // La zone ombrée suit la grille regardée
        const demi = this.taille * 0.8;
        Object.assign(this.soleil.shadow.camera, { left: -demi, right: demi, top: demi, bottom: -demi, near: 1, far: 90 });
        this.scene.add(this.soleil, this.soleil.target);
    }

    /** Le temps qu'il fait. Le soleil est partagé (mer, fumées, ombres) : on change sa direction sur place. */
    habiller(nom) {
        const ambiance = (this.ambiance = AMBIANCES[nom]);
        DIRECTION_SOLEIL.set(...ambiance.soleil).normalize();
        this.soleil.color.set(ambiance.lumiere);
        this.soleil.intensity = ambiance.force;
        this.mer.habiller(ambiance);
        this.tempete?.retirer();
        this.tempete = nom === 'tempete' && !CALME ? new Tempete(this.scene, this.taille) : null;
        if (this.decalage) this.#placerSoleil(this.controles.target);
    }

    /**
     * Le temps ralentit (vitesse < 1) ou reprend (1) : animations, mer et sons.
     * La transition dure `duree` vraies secondes.
     */
    ralentir(vitesse, duree = 0) {
        const depart = this.effets.vitesse, debut = performance.now();
        const numero = (this.rythme = Symbol());
        const pas = () => {
            if (this.rythme !== numero) return;
            const p = duree ? Math.min(1, (performance.now() - debut) / (duree * 1000)) : 1;
            this.effets.vitesse = THREE.MathUtils.lerp(depart, vitesse, p);
            this.horloge.setTimescale(this.effets.vitesse);
            sons.ralentir(this.effets.vitesse);
            if (p < 1) setTimeout(pas, 16);
        };
        pas();
    }

    /* ------------------------------------------------------------------
     * Souris → case : le Raycaster lance un "rayon" depuis la caméra à travers
     * la position de la souris et donne le point touché sur l'eau.
     * Les cases mesurent 1 unité : arrondir ce point donne la case.
     * ------------------------------------------------------------------ */
    #installerSouris() {
        const raycaster = new THREE.Raycaster();
        const souris = new THREE.Vector2();
        const canvas = this.renderer.domElement;

        const lancerRayon = (evenement) => {
            const rect = canvas.getBoundingClientRect();
            // Coordonnées normalisées : de -1 à +1 sur chaque axe
            souris.x = ((evenement.clientX - rect.left) / rect.width) * 2 - 1;
            souris.y = -((evenement.clientY - rect.top) / rect.height) * 2 + 1;
            raycaster.setFromCamera(souris, this.camera);
        };
        const borner = (v) => THREE.MathUtils.clamp(Math.round(v), 0, this.taille - 1);

        /** Point de l'eau sous la souris. L'eau n'est pas plate : on vise à 0, puis à la hauteur trouvée là. */
        const eau = new THREE.Plane(new THREE.Vector3(0, 1, 0), 0);
        const pointSurLEau = (evenement) => {
            lancerRayon(evenement);
            eau.constant = 0;
            const point = raycaster.ray.intersectPlane(eau, new THREE.Vector3());
            if (!point) return null;
            eau.constant = -hauteurEau(point.x, point.z, this.temps);
            return raycaster.ray.intersectPlane(eau, point);
        };
        /** Case du point sur cette grille, ou null s'il est à plus de `tolerance` cases du bord. */
        const caseDe = (point, grille, tolerance = 0) => {
            const [x, y] = [point.x - grille.position.x, point.z - grille.position.z];
            const dehors = (v) => v < -0.5 - tolerance || v > this.taille - 0.5 + tolerance;
            return dehors(x) || dehors(y) ? null : { grille: grille.nom, x: borner(x), y: borner(y) };
        };

        const caseSousLaSouris = (evenement) => {
            const point = pointSurLEau(evenement);
            return point && (caseDe(point, this.grilles.alliee) ?? caseDe(point, this.grilles.ennemie));
        };

        // Glisser-déposer : la case la plus proche, même si la souris dépasse un peu de la grille.
        // Renvoie null trop loin de la grille, ou quand la souris est sur un panneau.
        this.caseProche = (evenement, nomGrille, tolerance = 1.5) => {
            if (document.elementFromPoint(evenement.clientX, evenement.clientY) !== canvas) return null;
            const point = pointSurLEau(evenement);
            return point && caseDe(point, this.grilles[nomGrille], tolerance);
        };

        canvas.addEventListener('pointermove', (e) => this.onSurvol?.(caseSousLaSouris(e)));
        canvas.addEventListener('pointerleave', () => this.onSurvol?.(null));

        // On distingue un "clic" d'un "glisser" (pour tourner la caméra)
        let depart = null;
        // onAppui renvoie true si l'appui attrape un navire : alors la caméra ne doit pas tourner.
        // `true` (capture) sur le conteneur : on passe AVANT OrbitControls, qui écoute le canvas.
        this.conteneur.addEventListener('pointerdown', (e) => {
            if (e.button !== 0 || !this.onAppui?.(caseSousLaSouris(e), e)) return;
            e.stopPropagation();
            depart = null;
        }, true);
        canvas.addEventListener('pointerdown', (e) => (depart = e.button === 0 ? { x: e.clientX, y: e.clientY } : null));
        canvas.addEventListener('pointerup', (e) => {
            if (depart && Math.hypot(e.clientX - depart.x, e.clientY - depart.y) < 6) {
                const caseCliquee = caseSousLaSouris(e);
                if (caseCliquee) this.onClic?.(caseCliquee);
            }
            depart = null;
        });
    }

    /** Lettres (colonnes) et chiffres (lignes) autour d'une grille, comme au vrai jeu. */
    #ajouterCoordonnees(grille, couleur) {
        for (let i = 0; i < this.taille; i++) {
            const lettre = creerTexte(nomColonne(i), couleur);
            lettre.position.set(i, 0.05, -0.95);
            const chiffre = creerTexte(String(i + 1), couleur);
            chiffre.position.set(-0.95, 0.05, i);
            grille.add(lettre, chiffre);
        }
    }

    /* ------------------------------ Caméra ------------------------------ */

    /**
     * Où placer la caméra pour que la vue demandée tienne dans la zone libre de l'écran ?
     * On essaie plusieurs distances (dichotomie) et on garde la plus courte où la grille,
     * projetée à l'écran, n'est ni trop large ni trop haute. Puis on décale l'image pour la centrer.
     */
    #cadrer(vue) {
        const { clientWidth: largeur, clientHeight: hauteur } = this.conteneur;
        const { haut = 20, bas = 20, gauche = 20, droite = 20 } = this.marges();

        const noms = vue === 'ensemble' ? ['alliee', 'ennemie'] : [vue];
        const coins = noms.flatMap((nom) => {
            const { x, z } = this.grilles[nom].position;
            return [[-1.4, -1.4], [this.taille - 0.5, -1.4], [-1.4, this.taille - 0.5], [this.taille - 0.5, this.taille - 0.5]]
                .map(([dx, dz]) => new THREE.Vector3(x + dx, 0, z + dz));
        });
        const cible = new THREE.Box3().setFromPoints(coins).getCenter(new THREE.Vector3());
        // Ma flotte : vue de biais, plus spectaculaire. Grille ennemie : vue plus haute, pour viser.
        // Écran en hauteur (téléphone) : presque du dessus, les cases sont plus grandes sous le doigt.
        const direction = largeur < hauteur ? [0, 1, 0.34] : { alliee: this.plongee ? [-0.12, 1, 0.66] : [-0.3, 0.72, 0.8], ennemie: [0, 1, 0.62], ensemble: [0, 1, 0.8] }[vue];
        const recul = new THREE.Vector3(...direction).normalize();

        const essai = this.camera.clone();
        const limiteX = (largeur - gauche - droite) / largeur;
        const limiteY = (hauteur - haut - bas) / hauteur;
        essai.clearViewOffset();
        let [min, max] = [2, this.taille * 12];
        let centre = { x: 0, y: 0 };
        for (let i = 0; i < 24; i++) {
            const distance = (min + max) / 2;
            essai.position.copy(cible).addScaledVector(recul, distance);
            essai.lookAt(cible);
            essai.updateMatrixWorld();
            const points = coins.map((coin) => coin.clone().project(essai)); // position à l'écran, de -1 à +1
            const [xs, ys] = [points.map((p) => p.x), points.map((p) => p.y)];
            const tient = Math.max(...xs) - Math.min(...xs) < 2 * limiteX && Math.max(...ys) - Math.min(...ys) < 2 * limiteY;
            if (tient) {
                max = distance;
                centre = { x: (Math.max(...xs) + Math.min(...xs)) / 2, y: (Math.max(...ys) + Math.min(...ys)) / 2 };
            } else min = distance;
        }
        // Décalage de l'image en pixels : centre de la grille → centre de la zone libre (entre les panneaux)
        const decalage = new THREE.Vector2((centre.x * largeur + droite - gauche) / 2, (-centre.y * hauteur + bas - haut) / 2);
        return { cible, position: cible.clone().addScaledVector(recul, max), distance: max, decalage };
    }

    /**
     * Déplace la caméra vers 'alliee', 'ennemie' ou 'ensemble'. Promesse tenue à l'arrivée.
     * recadrer = true : la place libre a changé (journal ouvert ou fermé), on bouge même si la vue est la même.
     */
    async viser(vue, recadrer = false) {
        if (this.enCinema) this.cinematique.passer(true); // un tir arrive : le jeu passe avant le film
        if (vue === this.vue && !this.deplacement && !recadrer) return;
        this.vue = vue;
        if (this.film) this.controles.target.copy(this.film.regard); // on repart de ce que la caméra cinéma regardait
        this.film = null;
        const arrivee = this.#cadrer(vue);
        this.#placerSoleil(arrivee.cible);
        if (CALME) return this.#placerCamera(arrivee);

        const depart = { position: this.camera.position.clone(), cible: this.controles.target.clone(), decalage: this.decalage.clone() };
        const numero = (this.deplacement = Symbol()); // un nouveau déplacement annule l'ancien
        this.controles.enabled = false;
        await this.effets.jouer(1.1, (p) => {
            if (this.deplacement !== numero) return;
            const t = THREE.MathUtils.smootherstep(p, 0, 1);
            this.camera.position.lerpVectors(depart.position, arrivee.position, t);
            this.controles.target.lerpVectors(depart.cible, arrivee.cible, t);
            this.camera.lookAt(this.controles.target);
            this.#decaler(new THREE.Vector2().lerpVectors(depart.decalage, arrivee.decalage, t));
        });
        if (this.deplacement === numero) this.#placerCamera(arrivee);
    }

    #decaler(decalage) {
        this.decalage = decalage;
        const { clientWidth: largeur, clientHeight: hauteur } = this.conteneur;
        this.camera.setViewOffset(largeur, hauteur, decalage.x, decalage.y, largeur, hauteur);
    }

    #placerCamera({ cible, position, distance, decalage }) {
        this.deplacement = this.film = null;
        this.#decaler(decalage);
        this.camera.position.copy(position);
        this.camera.lookAt(cible);
        this.guide.position.copy(position);
        this.controles.target.copy(cible);
        this.controles.maxDistance = distance * 1.5;
        this.controles.update();
        this.controles.enabled = true;
    }

    /**
     * La caméra parcourt à chaque image une part du chemin qui la sépare du guide. La part dépend
     * du temps écoulé (delta) : même douceur sur un écran à 60 ou à 320 images par seconde.
     */
    #suivreGuide(delta) {
        const { target } = this.controles;
        const ici = new THREE.Spherical().setFromVector3(this.camera.position.clone().sub(target));
        const but = new THREE.Spherical().setFromVector3(this.guide.position.clone().sub(target));
        const part = 1 - Math.exp(-delta * 18);
        const tour = but.theta - ici.theta;
        ici.theta += Math.atan2(Math.sin(tour), Math.cos(tour)) * part; // par le plus court chemin
        ici.phi += (but.phi - ici.phi) * part;
        ici.radius += (but.radius - ici.radius) * part;
        this.camera.position.setFromSpherical(ici).add(target);
        this.camera.lookAt(target);
    }

    /* ------------------------------ Cinématique d'ouverture ------------------------------ */

    /** Prépare le film et montre sa première image. `style` : voir anime/Cinematique.js. */
    preparerCinematique(options) {
        this.controles.enabled = false;
        this.cinematique = new Cinematique(this, options);
        return this.cinematique;
    }

    /** Le film tient-il encore la caméra ? */
    get enCinema() {
        return Boolean(this.cinematique && !this.cinematique.terminee);
    }

    /** Où la caméra devra se trouver pour jouer. */
    cadrage() {
        return this.#cadrer(this.vue);
    }

    /** Le film place la caméra. k : 0 = plein écran, 1 = image centrée entre les panneaux. */
    filmer(oeil, cible, decalage, k) {
        this.camera.position.copy(oeil);
        this.camera.lookAt(cible);
        this.#decaler(new THREE.Vector2().lerpVectors(new THREE.Vector2(), decalage ?? new THREE.Vector2(), k));
        this.#placerSoleil(cible.clone().setY(0));
    }

    /** Grilles, lettres et chiffres : 0 = invisibles, 1 = normaux. */
    voilerGrilles(k) {
        this.mer.uniforms.grilles.value.forEach((g) => (g.w = k));
        for (const grille of Object.values(this.grilles)) {
            grille.children.forEach((o) => o.isSprite && (o.material.opacity = k));
        }
    }

    reprendreLaMain() {
        const cadrage = this.#cadrer(this.vue);
        this.voilerGrilles(1);
        this.#placerCamera(cadrage);
        this.#placerSoleil(cadrage.cible);
    }

    /** Le film a échoué : on joue sans lui. */
    abandonnerCinematique() {
        if (this.enCinema) this.cinematique.terminee = true;
        this.fermerCinematique();
        this.ralentir(1);
        this.reprendreLaMain();
    }

    /** Promesse tenue quand les images s'enchaînent bien (programmes de la carte graphique prêts) : 1,5 s au plus. */
    async stable() {
        const debut = performance.now();
        let avant = debut, bonnes = 0;
        while (bonnes < 6 && performance.now() - debut < 1500) {
            await Promise.race([new Promise(requestAnimationFrame), new Promise((r) => setTimeout(r, 200))]);
            const ici = performance.now();
            bonnes = ici - avant < 34 ? bonnes + 1 : 0;
            avant = ici;
        }
    }

    fermerCinematique() {
        this.cinematique?.ranger();
        this.cinematique = null;
    }

    #placerSoleil(cible) {
        this.soleil.target.position.copy(cible);
        this.soleil.position.copy(cible).addScaledVector(DIRECTION_SOLEIL, 45);
        this.mer.centrer(cible.x, cible.z); // l'eau la plus détaillée, sous la grille regardée
    }

    #redimensionner() {
        const { clientWidth: largeur, clientHeight: hauteur } = this.conteneur;
        if (!largeur || !hauteur) return; // page cachée
        this.camera.aspect = largeur / hauteur;
        this.renderer.setSize(largeur, hauteur);
        this.effets.redimensionner(hauteur * this.renderer.getPixelRatio(), this.camera.fov);
        if (this.enCinema) return void (this.cinematique.arrivee = null); // le film recalculera son arrivée
        const cadrage = this.#cadrer(this.vue);
        this.#placerCamera(cadrage);
        this.#placerSoleil(cadrage.cible);
    }

    #animer(temps) {
        if (!this.fluidite.aDessiner(temps)) return;
        this.horloge.update(temps);
        const delta = Math.min(this.horloge.getDelta(), 0.1);
        const t = this.horloge.getElapsed(); // secondes écoulées depuis le début
        if (!CALME) this.temps = t;
        const eau = (objet) => {
            const { x, z } = objet.parent.position;
            return hauteurEau(x + objet.position.x, z + objet.position.z, this.temps);
        };
        for (const grille of Object.values(this.grilles)) {
            this.navires[grille.nom].forEach((n) => {
                n.animer(this.temps, delta);
                if (n.naufrage > 0 && n.naufrage < 1 && !CALME) this.#bouillonner(n, delta);
            });
            grille.flotter(this.temps);
            for (const caisse of this.caisses[grille.nom]) {
                caisse.position.y = eau(caisse) - 0.03;
                caisse.rotation.z = Math.sin(this.temps + caisse.position.z) * 0.08;
            }
        }
        this.effets.foyers.forEach(({ position }) => (position.y = hauteurEau(position.x, position.z, this.temps) + 0.12));
        // Écume : la grille regardée d'abord (dans les grandes parties, il n'y en a pas pour tout le monde)
        const [devant, derriere] = this.vue === 'ennemie' ? ['ennemie', 'alliee'] : ['alliee', 'ennemie'];
        this.cinematique?.animer(this.temps, delta);
        this.mer.animer(this.temps, [...(this.cinematique?.acteurs ?? []), ...this.navires[devant].values(), ...this.navires[derriere].values()]);
        this.vie?.animer(this.temps, delta);
        this.tempete?.animer(this.temps, delta, this.controles.target);
        this.effets.animer(t, delta, this.temps);
        if (this.enCinema) {
            // la caméra est déjà placée (anime/Cinematique.js)
        } else if (this.film) {
            this.film.animer(delta);
            this.#decaler(this.decalage.multiplyScalar(Math.exp(-delta * 4))); // la caméra cinéma vise le centre de l'écran
        } else if (this.controles.enabled) this.#suivreGuide(delta);
        const secousse = CALME ? 0 : this.effets.anime.secousse * 0.03;
        if (secousse) {
            this.camera.rotateX(Math.sin(t * 71) * secousse); // effacé à l'image suivante par lookAt
            this.camera.rotateY(Math.sin(t * 57) * secousse);
        }
        this.renderer.render(this.scene, this.camera);
        this.vignette.dessiner(this.renderer, this.scene);
        this.fluidite.mesurer(delta);
    }

    /* ------------------------- Objets du jeu ------------------------- */

    /** Télécharge les modèles de ces navires avant qu'ils soient posés. */
    precharger(navires) {
        precharger([...navires.map((n) => fichierNavire(n) + (this.leger ? '-leger' : '')), 'caisse']);
    }

    /** Promesse tenue quand tous les modèles demandés sont là et dessinés. suivi(part) : 0 → 1. */
    async chargee(suivi) {
        await modelesArrives(suivi);
        for (let i = 0; i < 3; i++) await new Promise(requestAnimationFrame); // la carte graphique les prépare à la première image
    }

    /** Position dans le monde 3D du centre de la case (x, y). */
    #lieu(nomGrille, x, y, hauteur = 0) {
        return this.grilles[nomGrille].position.clone().add(new THREE.Vector3(x, hauteur, y));
    }

    /**
     * Ajoute un navire { nom, taille, x, y, orientation }.
     * allie : navire d'un coéquipier (teinte bleutée) ; coule : déjà coulé.
     */
    ajouterNavire(nomGrille, navire, { coule = false, allie = false } = {}) {
        const navire3D = new Navire3D(navire, { coule, allie, leger: this.leger });
        this.grilles[nomGrille].add(navire3D);
        this.navires[nomGrille].set(cleNavire(navire), navire3D);
        return navire3D;
    }

    /** Placement : crée ou déplace un navire. porte = true : il flotte au-dessus de l'eau, dans la main du joueur. */
    poserNavire(nomGrille, navire, porte = false) {
        const navire3D = this.navires[nomGrille].get(cleNavire(navire)) ?? this.ajouterNavire(nomGrille, navire);
        navire3D.deplacer(navire, porte);
    }

    retirerNavire(nomGrille, navire) {
        const navire3D = this.navires[nomGrille].get(cleNavire(navire));
        if (navire3D) this.grilles[nomGrille].remove(navire3D);
        this.navires[nomGrille].delete(cleNavire(navire));
    }

    /**
     * Fait couler le navire sous nos yeux (un navire ennemi inconnu jusque-là apparaît d'abord).
     * grosPlan : la caméra s'approche ; le prochain `viser` la ramène.
     */
    coulerNavire(nomGrille, navire, grosPlan = false) {
        const navire3D = this.navires[nomGrille].get(cleNavire(navire)) ?? this.ajouterNavire(nomGrille, navire);
        if (!navire3D.coule && !CALME) {
            this.#exploserEncore(navire3D);
            if (grosPlan) this.#commencerFilm().approcher(navire3D.getWorldPosition(new THREE.Vector3()), navire.taille);
        }
        navire3D.couler();
    }

    /** Un point du pont : `part` va de -1 (poupe) à 1 (proue). */
    #surLePont(navire3D, part) {
        const lieu = navire3D.localToWorld(new THREE.Vector3(part * navire3D.navire.taille * 0.4, 0, 0));
        return lieu.setY(hauteurEau(lieu.x, lieu.z, this.temps));
    }

    /** Naufrage : les soutes sautent l'une après l'autre. */
    async #exploserEncore(navire3D) {
        for (const part of [-0.7, 0.55, -0.1]) {
            await this.effets.jouer(0.45, () => {});
            this.effets.explosion(this.#surLePont(navire3D, part), 0.65);
        }
    }

    /** Naufrage : l'air s'échappe de la coque et l'eau bouillonne. */
    #bouillonner(navire3D, delta) {
        const demi = navire3D.navire.taille * 0.45;
        const c = Math.abs(Math.cos(navire3D.rotation.y));
        this.effets.anime.bouillons(navire3D.getWorldPosition(new THREE.Vector3()), { x: c * demi + 0.3, z: (1 - c) * demi + 0.3 }, delta);
    }

    /**
     * Met les navires d'une grille d'accord avec la liste du serveur, sans recréer
     * ceux qui sont déjà là (sinon un naufrage en cours serait interrompu).
     */
    majNavires(nomGrille, liste) {
        const voulus = new Set(liste.map(cleNavire));
        this.navires[nomGrille].forEach((navire3D, cle) => {
            if (voulus.has(cle)) return;
            this.grilles[nomGrille].remove(navire3D);
            this.navires[nomGrille].delete(cle);
        });
        for (const navire of liste) {
            const present = this.navires[nomGrille].get(cleNavire(navire));
            if (!present) this.ajouterNavire(nomGrille, navire, navire);
            else if (navire.coule) present.couler();
        }
    }

    /** Ajoute une caisse bonus sur la case (x, y). */
    ajouterCaisse(nomGrille, x, y) {
        const caisse = new THREE.Group();
        caisse.position.set(x, 0, y);
        caisse.rotation.y = Math.PI / 5;
        poserModele(caisse, 'caisse').catch((e) => console.error('Modèle 3D introuvable', e));
        this.grilles[nomGrille].add(caisse);
        this.caisses[nomGrille].push(caisse);
    }

    /** Supprime les caisses et les marqueurs de tir (les navires sont gérés par majNavires). */
    effacerMarqueurs(nomGrille) {
        const grille = this.grilles[nomGrille];
        [...this.caisses[nomGrille], ...this.textes[nomGrille]].forEach((o) => grille.remove(o));
        this.caisses[nomGrille] = [];
        this.textes[nomGrille] = [];
        grille.effacerMarqueurs();
        this.#majFoyers();
    }

    /** Supprime tous les objets posés sur une grille (navires, caisses, marqueurs). */
    viderGrille(nomGrille) {
        this.majNavires(nomGrille, []);
        this.effacerMarqueurs(nomGrille);
    }

    /**
     * Marque une case après un tir ou un sonar : rate, touche, coule, caisse, brouille,
     * revele_occupe, revele_vide. La case change de couleur et reçoit un pion.
     */
    ajouterMarqueur(nomGrille, x, y, type) {
        const grille = this.grilles[nomGrille];
        grille.fonds.set(`${x},${y}`, type);
        grille.peindre(x, y, ...FONDS[type]);
        grille.poserPion(type, x, y);
        if (type === 'brouille') {
            const texte = creerTexte('?', '#f3efe6');
            texte.position.set(x, 0.35, y);
            grille.add(texte);
            this.textes[nomGrille].push(texte);
        }
        if (type === 'touche' || type === 'coule') this.#majFoyers();
    }

    /** Toutes les cases touchées brûlent (moins fort une fois le navire coulé). */
    #majFoyers() {
        this.effets.foyers = Object.values(this.grilles).flatMap((grille) =>
            [...grille.fonds]
                .filter(([, type]) => type === 'touche' || type === 'coule')
                .map(([cle, type]) => {
                    const [x, y] = cle.split(',').map(Number);
                    // hauteur : sur ma grille, les flammes sortent du pont, pas de la coque
                    return { position: this.#lieu(grille.nom, x, y, 0.12), force: type === 'coule' ? 0.25 : 1, hauteur: grille.nom === 'alliee' && type === 'touche' ? 0.2 : 0 };
                }),
        );
    }

    /** D'où arrivent les tirs dont on ne voit pas le canon : l'horizon, toujours au même endroit (rien ne trahit l'ennemi). */
    #horizon(nomGrille, arrivee) {
        const camp = nomGrille === 'ennemie' ? -1 : 1; // l'obus vient du camp d'en face
        return arrivee.clone().add(new THREE.Vector3(camp * this.taille * 0.9, 0.5, this.taille * 0.35));
    }

    /**
     * Un obus tombe sur la case. duree = 0 : pas d'obus.
     * tireur : { nom?, allie? } = le navire de mon camp qui tire (voir mettreEnJoue).
     * tireur.final : le tir gagnant. La caméra le suit toujours, et le temps ralentit avant l'impact.
     */
    async tirerObus(nomGrille, x, y, duree, tireur = {}) {
        if (CALME || !duree) return;
        const arrivee = this.#lieu(nomGrille, x, y, 0.1);
        // Notre canon n'est montré que s'il y a peu de tirs : sinon ce serait trop long
        const navire = nomGrille === 'ennemie' && duree >= 0.8 ? mettreEnJoue([...this.navires.alliee.values()], tireur, arrivee) : null;
        const film = tireur.final || (this.cinema && navire) ? this.#commencerFilm() : null;
        let ralenti = false;
        const suivi = film && ((obus, _, p) => {
            film.suivre(obus, arrivee, p);
            if (!tireur.final || p < 0.55 || ralenti) return;
            ralenti = true;
            this.ralentir(0.28, 0.35);
        });
        if (!navire) {
            sons.jouer('canon-loin');
            return this.effets.tirerObus(this.#horizon(nomGrille, arrivee), arrivee, film ? 1.5 : duree, { suivi });
        }
        film?.derriere(navire.visee[0].tourelle.canon.getWorldPosition(new THREE.Vector3()), arrivee);
        const [bouche] = await this.#ouvrirLeFeu(navire, arrivee, { film });
        this.effets.anime.boucheAFeu(bouche);
        await this.effets.tirerObus(bouche.position, arrivee, film ? 1.5 : duree, { suivi });
        if (film && !tireur.final) this.effets.jouer(1.1, () => {}).then(() => this.film === film && this.viser(this.vue));
    }

    #commencerFilm() {
        this.controles.enabled = false;
        this.deplacement = Symbol(); // annule un déplacement de caméra en cours
        return (this.film = new Travelling(this.camera, this.controles.target));
    }

    /** Les tourelles se tournent (dans la vignette, ou devant la caméra cinéma), puis tirent. */
    async #ouvrirLeFeu(navire, cible, { film = null, tourelles = 1 } = {}) {
        if (!film) this.vignette.ouvrir(navire, cible, this.marges());
        await this.effets.jouer(film ? 0.85 : 0.5, () => {});
        const bouches = navire.tirer(tourelles);
        this.effets.jouer(1.1, () => {}).then(() => {
            navire.relacher();
            this.vignette.fermer();
        });
        return bouches;
    }

    /**
     * Joue l'arrivée d'une arme spéciale sur les cases touchées.
     * @returns {Promise<boolean>} true si elle a été jouée : les tirs suivants n'ont plus besoin d'obus
     */
    async animerArme(nomGrille, { nom, navire: nomNavire }, cases, { allie = false } = {}) {
        if (CALME || !cases.length) return false;
        const lieux = cases.map(([x, y]) => this.#lieu(nomGrille, x, y, 0.1));
        const [x, y] = cases[0];
        const auCanon = nomGrille === 'ennemie' && !['Raid aérien', 'Torpille'].includes(nom);
        const navire = auCanon ? mettreEnJoue([...this.navires.alliee.values()], { nom: nomNavire, allie }, lieux[0]) : null;
        await this.effets.anime.arme(nom, lieux, {
            bouches: navire ? await this.#ouvrirLeFeu(navire, lieux[0], { tourelles: nom === 'Bordée' ? 3 : 1 }) : [],
            loin: this.#horizon(nomGrille, lieux[0]),
            bord: this.#lieu(nomGrille, -1.6, y, 0),
            colonne: [this.#lieu(nomGrille, x, 0), this.#lieu(nomGrille, x, this.taille - 1)],
        });
        return true;
    }

    /** Animation d'impact : gerbe d'eau, explosion ou éclat. */
    animerImpact(nomGrille, x, y, resultat) {
        const lieu = this.#lieu(nomGrille, x, y);
        lieu.y = hauteurEau(lieu.x, lieu.z, this.temps);
        if (resultat === 'touche') this.effets.explosion(lieu, 1);
        else if (resultat === 'coule') this.effets.explosion(lieu, 2);
        else if (resultat === 'pose') this.effets.remous(lieu);
        else if (resultat === 'caisse') this.effets.anime.butin(lieu);
        else if (resultat === 'brouille') this.effets.eclat(lieu, COULEURS.brouille);
        else this.effets.gerbe(lieu);
    }

    /** Colore une liste de cases (viseur, aperçu du placement). */
    surligner(nomGrille, cases, couleur) {
        const apercu = `${nomGrille}|${couleur}|${cases.join(';')}`;
        if (apercu === this.apercu) return; // la souris a bougé sans changer de case
        this.apercu = apercu;
        this.grilles.alliee.reinitialiserCouleurs();
        this.grilles.ennemie.reinitialiserCouleurs();
        cases.forEach(([x, y]) => this.grilles[nomGrille].peindre(x, y, couleur, 0.6));
    }
}

/**
 * Identifiant d'un navire : deux navires ne peuvent pas occuper la même case.
 * Pendant le placement, mes navires se déplacent : ils ont une clé fixe (`cle`).
 */
const cleNavire = (n) => n.cle ?? `${n.nom}|${n.x},${n.y}|${n.orientation}`;

/** Crée un petit texte 2D toujours tourné vers la caméra (un Sprite avec une texture dessinée dans un canvas). */
function creerTexte(texte, couleur) {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 96;
    const ctx = canvas.getContext('2d');
    ctx.font = '600 56px Archivo, sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.shadowColor = 'rgba(4, 40, 54, 0.9)';
    ctx.shadowBlur = 8;
    ctx.fillStyle = couleur;
    ctx.fillText(texte, 48, 51);

    const image = new THREE.CanvasTexture(canvas);
    image.colorSpace = THREE.SRGBColorSpace;
    const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: image, depthWrite: false, depthTest: false, toneMapped: false }));
    sprite.scale.setScalar(0.72);
    sprite.renderOrder = 2;
    return sprite;
}
