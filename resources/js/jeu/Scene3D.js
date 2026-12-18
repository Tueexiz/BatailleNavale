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
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

export const COULEURS = {
    eau: 0x14466e,
    eauSurvol: 0x1f6aa0,
    valide: 0x3ee0c5,
    invalide: 0xff5a4e,
    navire: 0x8a9bb0,
    caisse: 0xf5c24c,
};

/** Une grille de N×N cases. C'est un THREE.Group : on la déplace d'un bloc. */
class Grille3D extends THREE.Group {
    constructor(nom, taille) {
        super();
        this.nom = nom; // 'alliee' ou 'ennemie'
        this.taille = taille;
        this.cases = []; // cases[y][x] = mesh de la case

        const forme = new THREE.BoxGeometry(0.94, 0.12, 0.94); // partagée par toutes les cases
        for (let y = 0; y < taille; y++) {
            this.cases[y] = [];
            for (let x = 0; x < taille; x++) {
                const materiau = new THREE.MeshStandardMaterial({ color: COULEURS.eau, roughness: 0.4 });
                const caseMesh = new THREE.Mesh(forme, materiau);
                caseMesh.position.set(x, 0, y); // x = colonne, z = ligne
                // userData : on range nos propres infos dans l'objet 3D pour les retrouver au clic
                caseMesh.userData = { grille: nom, x, y };
                this.add(caseMesh);
                this.cases[y][x] = caseMesh;
            }
        }
    }

    colorer(x, y, couleur) {
        this.cases[y]?.[x]?.material.color.setHex(couleur);
    }

    /** Remet toutes les cases en couleur "eau". */
    reinitialiserCouleurs() {
        this.cases.flat().forEach((c) => c.material.color.setHex(COULEURS.eau));
    }
}

export class Scene3D {
    /**
     * @param {HTMLElement} conteneur  la <div> où placer le canvas
     * @param {number} taille          taille des grilles (10 en 1v1)
     */
    constructor(conteneur, taille = 10) {
        this.conteneur = conteneur;
        this.taille = taille;
        this.objets = { alliee: [], ennemie: [] }; // bateaux / caisses posés, pour pouvoir les retirer

        // 1. La scène
        this.scene = new THREE.Scene();
        this.scene.background = new THREE.Color(0x07111f);
        this.scene.fog = new THREE.Fog(0x07111f, 25, 60);

        // 2. La caméra : 45° d'angle de vue, placée en hauteur, qui regarde le centre
        this.camera = new THREE.PerspectiveCamera(45, 1, 0.1, 200);
        this.camera.position.set(0, taille * 1.7, taille * 1.6);

        // 3. Le renderer
        this.renderer = new THREE.WebGLRenderer({ antialias: true });
        this.renderer.setPixelRatio(window.devicePixelRatio);
        conteneur.appendChild(this.renderer.domElement);

        // Contrôles souris : tourner autour du plateau (sans passer dessous)
        this.controles = new OrbitControls(this.camera, this.renderer.domElement);
        this.controles.enablePan = false;
        this.controles.maxPolarAngle = Math.PI / 2.4;
        this.controles.minDistance = 8;
        this.controles.maxDistance = 40;

        // Lumières : une ambiante (douce partout) + une directionnelle (comme le soleil)
        this.scene.add(new THREE.AmbientLight(0xffffff, 0.6));
        const soleil = new THREE.DirectionalLight(0xffffff, 2);
        soleil.position.set(5, 15, 8);
        this.scene.add(soleil);

        // L'océan sous les grilles
        const ocean = new THREE.Mesh(
            new THREE.PlaneGeometry(200, 200),
            new THREE.MeshStandardMaterial({ color: 0x0a2440, roughness: 0.8 }),
        );
        ocean.rotation.x = -Math.PI / 2; // un plan est vertical par défaut : on le couche
        ocean.position.y = -0.1;
        this.scene.add(ocean);

        // 4. Les deux grilles, côte à côte (alliée à gauche, ennemie à droite)
        const ecart = taille / 2 + 1.5;
        this.grilles = {
            alliee: new Grille3D('alliee', taille),
            ennemie: new Grille3D('ennemie', taille),
        };
        this.grilles.alliee.position.set(-ecart - taille / 2 + 0.5, 0, -taille / 2 + 0.5);
        this.grilles.ennemie.position.set(ecart - taille / 2 + 0.5, 0, -taille / 2 + 0.5);
        this.scene.add(this.grilles.alliee, this.grilles.ennemie);

        this.#installerSouris();
        this.#redimensionner();
        new ResizeObserver(() => this.#redimensionner()).observe(conteneur);

        // Boucle d'animation : appelée ~60 fois par seconde
        this.horloge = new THREE.Timer();
        this.renderer.setAnimationLoop((temps) => this.#animer(temps));
    }

    /* ------------------------------------------------------------------
     * Souris → case : le Raycaster lance un "rayon" depuis la caméra à travers
     * la position de la souris et renvoie les objets 3D qu'il traverse.
     * ------------------------------------------------------------------ */
    #installerSouris() {
        const raycaster = new THREE.Raycaster();
        const souris = new THREE.Vector2();
        const toutesLesCases = [...this.grilles.alliee.children, ...this.grilles.ennemie.children];

        const caseSousLaSouris = (evenement) => {
            const rect = this.renderer.domElement.getBoundingClientRect();
            // Coordonnées normalisées : de -1 à +1 sur chaque axe
            souris.x = ((evenement.clientX - rect.left) / rect.width) * 2 - 1;
            souris.y = -((evenement.clientY - rect.top) / rect.height) * 2 + 1;
            raycaster.setFromCamera(souris, this.camera);
            const touche = raycaster.intersectObjects(toutesLesCases, false)[0];
            return touche ? touche.object.userData : null; // { grille, x, y }
        };

        this.renderer.domElement.addEventListener('pointermove', (e) => this.onSurvol?.(caseSousLaSouris(e)));

        // On distingue un "clic" d'un "glisser" (pour tourner la caméra)
        let depart = null;
        this.renderer.domElement.addEventListener('pointerdown', (e) => (depart = { x: e.clientX, y: e.clientY }));
        this.renderer.domElement.addEventListener('pointerup', (e) => {
            if (depart && Math.hypot(e.clientX - depart.x, e.clientY - depart.y) < 5) {
                const caseCliquee = caseSousLaSouris(e);
                if (caseCliquee) this.onClic?.(caseCliquee);
            }
            depart = null;
        });
    }

    #redimensionner() {
        const { clientWidth: largeur, clientHeight: hauteur } = this.conteneur;
        this.camera.aspect = largeur / hauteur;
        this.camera.updateProjectionMatrix();
        this.renderer.setSize(largeur, hauteur);
    }

    #animer(temps) {
        this.horloge.update(temps);
        const t = this.horloge.getElapsed(); // secondes écoulées depuis le début
        // Petit effet de houle : les bateaux montent et descendent doucement
        for (const objet of [...this.objets.alliee, ...this.objets.ennemie]) {
            objet.position.y = 0.25 + Math.sin(t * 1.5 + objet.position.x) * 0.04;
        }
        this.controles.update();
        this.renderer.render(this.scene, this.camera);
    }

    /* ------------------------- Objets du jeu ------------------------- */

    /** Ajoute un bateau de `taille` cases, à partir de la case (x, y). */
    ajouterNavire(nomGrille, x, y, taille, orientation) {
        const navire = new THREE.Group();
        const materiau = new THREE.MeshStandardMaterial({ color: COULEURS.navire, metalness: 0.6, roughness: 0.4 });

        const coque = new THREE.Mesh(new THREE.BoxGeometry(taille - 0.2, 0.35, 0.6), materiau);
        const pont = new THREE.Mesh(new THREE.BoxGeometry(Math.max(0.6, taille * 0.35), 0.35, 0.35), materiau);
        pont.position.y = 0.3;
        navire.add(coque, pont);

        // Le bateau est construit à l'horizontale ; on le tourne de 90° s'il est vertical
        const milieu = (taille - 1) / 2;
        if (orientation === 'H') {
            navire.position.set(x + milieu, 0.25, y);
        } else {
            navire.rotation.y = Math.PI / 2;
            navire.position.set(x, 0.25, y + milieu);
        }

        this.grilles[nomGrille].add(navire);
        this.objets[nomGrille].push(navire);
        return navire;
    }

    /** Ajoute une caisse bonus sur la case (x, y). */
    ajouterCaisse(nomGrille, x, y) {
        const caisse = new THREE.Mesh(
            new THREE.BoxGeometry(0.5, 0.5, 0.5),
            new THREE.MeshStandardMaterial({ color: COULEURS.caisse, emissive: 0x4a3500 }),
        );
        caisse.position.set(x, 0.25, y);
        caisse.rotation.y = Math.PI / 4;
        this.grilles[nomGrille].add(caisse);
        this.objets[nomGrille].push(caisse);
        return caisse;
    }

    /** Supprime tous les objets posés sur une grille. */
    viderGrille(nomGrille) {
        this.objets[nomGrille].forEach((o) => this.grilles[nomGrille].remove(o));
        this.objets[nomGrille] = [];
    }

    /** Colore une liste de cases (aperçu du placement). */
    surligner(nomGrille, cases, couleur) {
        this.grilles.alliee.reinitialiserCouleurs();
        this.grilles.ennemie.reinitialiserCouleurs();
        cases.forEach(([x, y]) => this.grilles[nomGrille].colorer(x, y, couleur));
    }
}
