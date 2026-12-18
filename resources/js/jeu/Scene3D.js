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
    navireAllie: 0x3f6fb5, // navires des coéquipiers (mode équipe)
    caisse: 0xf5c24c,
    coule: 0x3a2328,
    rate: 0xdfe8f2,
    touche: 0xff5a4e,
};

export const LETTRES = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';

/** Nom d'une colonne : 0 → A, 25 → Z, 26 → AA… (en 16v16 la grille fait 40 colonnes). */
export function nomColonne(x) {
    return x < 26 ? LETTRES[x] : LETTRES[Math.floor(x / 26) - 1] + LETTRES[x % 26];
}

/**
 * Une grille de N×N cases. C'est un THREE.Group : on la déplace d'un bloc.
 *
 * Les cases sont UN SEUL InstancedMesh : la même boîte dessinée N×N fois en un
 * seul appel à la carte graphique (un "draw call"). Avec un Mesh par case,
 * une grille 40×40 (16v16) ferait 1600 objets par grille : trop lent.
 * Chaque "instance" a sa position (matrice) et sa couleur (setColorAt).
 */
class Grille3D extends THREE.Group {
    constructor(nom, taille) {
        super();
        this.nom = nom; // 'alliee' ou 'ennemie'
        this.taille = taille;

        const forme = new THREE.BoxGeometry(0.94, 0.12, 0.94);
        // Matériau blanc : la couleur de chaque instance est multipliée par celle du matériau
        const materiau = new THREE.MeshStandardMaterial({ color: 0xffffff, roughness: 0.4 });
        this.cases = new THREE.InstancedMesh(forme, materiau, taille * taille);
        this.cases.userData.grille = nom; // pour savoir sur quelle grille on a cliqué

        const position = new THREE.Matrix4();
        for (let y = 0; y < taille; y++) {
            for (let x = 0; x < taille; x++) {
                position.setPosition(x, 0, y); // x = colonne, z = ligne
                this.cases.setMatrixAt(this.indice(x, y), position);
            }
        }
        this.reinitialiserCouleurs();
        this.add(this.cases);
    }

    /** Numéro de l'instance de la case (x, y) : ligne par ligne. */
    indice(x, y) {
        return y * this.taille + x;
    }

    /** L'inverse : numéro d'instance (donné par le Raycaster) → { grille, x, y }. */
    caseDepuisIndice(indice) {
        return { grille: this.nom, x: indice % this.taille, y: Math.floor(indice / this.taille) };
    }

    colorer(x, y, couleur) {
        if (x < 0 || y < 0 || x >= this.taille || y >= this.taille) return;
        this.cases.setColorAt(this.indice(x, y), new THREE.Color(couleur));
        this.cases.instanceColor.needsUpdate = true; // prévenir Three.js que les couleurs ont changé
    }

    /** Remet toutes les cases en couleur "eau". */
    reinitialiserCouleurs() {
        const eau = new THREE.Color(COULEURS.eau);
        for (let i = 0; i < this.taille * this.taille; i++) this.cases.setColorAt(i, eau);
        this.cases.instanceColor.needsUpdate = true;
    }
}

/* Formes et matériaux des marqueurs de tir : créés UNE fois et partagés par tous les marqueurs
   (une grande partie en équipe peut en compter des centaines). */
const FORMES = {
    anneau: new THREE.RingGeometry(0.25, 0.42, 24),
    boule: new THREE.SphereGeometry(0.2, 16, 12),
    pion: new THREE.CylinderGeometry(0.12, 0.12, 0.35, 12),
};
const MATERIAUX = {
    revele_occupe: new THREE.MeshBasicMaterial({ color: COULEURS.touche, side: THREE.DoubleSide }),
    revele_vide: new THREE.MeshBasicMaterial({ color: COULEURS.valide, side: THREE.DoubleSide }),
    touche: new THREE.MeshStandardMaterial({ color: COULEURS.touche, emissive: 0x991a12 }),
    caisse: new THREE.MeshStandardMaterial({ color: COULEURS.caisse }),
    rate: new THREE.MeshStandardMaterial({ color: COULEURS.rate }),
};

export class Scene3D {
    /**
     * @param {HTMLElement} conteneur  la <div> où placer le canvas
     * @param {number} taille          taille des grilles (10 en 1v1, jusqu'à 40 en 16v16)
     */
    constructor(conteneur, taille = 10) {
        this.conteneur = conteneur;
        this.taille = taille;
        this.objets = { alliee: [], ennemie: [] }; // bateaux / caisses posés, pour pouvoir les retirer
        this.marqueurs = { alliee: [], ennemie: [] }; // pions de tir (raté, touché...)
        this.animations = []; // impacts en cours d'animation

        // 1. La scène
        this.scene = new THREE.Scene();
        this.scene.background = new THREE.Color(0x07111f);
        this.scene.fog = new THREE.Fog(0x07111f, 25, 60);

        // 2. La caméra : 45° d'angle de vue, en hauteur et en biais, qui regarde le centre.
        //    Sa distance est calculée dans #redimensionner() pour que les 2 grilles tiennent à l'écran.
        this.camera = new THREE.PerspectiveCamera(45, 1, 0.1, 1000);
        this.directionCamera = new THREE.Vector3(0, 1, 0.85).normalize();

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

        // L'océan sous les grilles (plus grand pour les grandes grilles)
        const tailleOcean = Math.max(200, taille * 10);
        const ocean = new THREE.Mesh(
            new THREE.PlaneGeometry(tailleOcean, tailleOcean),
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
        this.#ajouterCoordonnees(this.grilles.alliee);
        this.#ajouterCoordonnees(this.grilles.ennemie);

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
        const toutesLesCases = [this.grilles.alliee.cases, this.grilles.ennemie.cases];

        const caseSousLaSouris = (evenement) => {
            const rect = this.renderer.domElement.getBoundingClientRect();
            // Coordonnées normalisées : de -1 à +1 sur chaque axe
            souris.x = ((evenement.clientX - rect.left) / rect.width) * 2 - 1;
            souris.y = -((evenement.clientY - rect.top) / rect.height) * 2 + 1;
            raycaster.setFromCamera(souris, this.camera);
            const touche = raycaster.intersectObjects(toutesLesCases, false)[0];
            if (!touche) return null;
            // Sur un InstancedMesh, le rayon nous donne le numéro de l'instance (= de la case)
            return this.grilles[touche.object.userData.grille].caseDepuisIndice(touche.instanceId); // { grille, x, y }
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

    /** Lettres (colonnes) et chiffres (lignes) autour d'une grille, comme au vrai jeu. */
    #ajouterCoordonnees(grille) {
        for (let i = 0; i < this.taille; i++) {
            const lettre = creerTexte(nomColonne(i));
            lettre.position.set(i, 0.1, -1);
            const chiffre = creerTexte(String(i + 1));
            chiffre.position.set(-1, 0.1, i);
            grille.add(lettre, chiffre);
        }
    }

    #redimensionner() {
        const { clientWidth: largeur, clientHeight: hauteur } = this.conteneur;
        this.camera.aspect = largeur / hauteur;
        this.camera.updateProjectionMatrix();
        this.renderer.setSize(largeur, hauteur);

        // Recul nécessaire pour voir toute la largeur (2 grilles + écart + coordonnées)
        // et toute la profondeur, selon l'angle de vue de la caméra.
        const angleVertical = THREE.MathUtils.degToRad(this.camera.fov);
        const angleHorizontal = 2 * Math.atan(Math.tan(angleVertical / 2) * this.camera.aspect);
        // (×1,1 : le bord de la grille le plus proche de la caméra paraît plus large, à cause de la perspective)
        const demiLargeur = this.taille * 1.1 + 3;
        const demiProfondeur = this.taille * 0.6;
        const distance = 1.12 * Math.max(demiLargeur / Math.tan(angleHorizontal / 2), demiProfondeur / Math.tan(angleVertical / 2));
        this.camera.position.copy(this.directionCamera).multiplyScalar(distance);
        this.controles.maxDistance = distance * 1.5;
        // Le brouillard suit la distance : sinon une grande grille (16v16) disparaîtrait dans la brume
        this.scene.fog.near = distance * 0.9;
        this.scene.fog.far = distance * 2.5;
    }

    #animer(temps) {
        this.horloge.update(temps);
        const t = this.horloge.getElapsed(); // secondes écoulées depuis le début
        // Petit effet de houle : les bateaux montent et descendent doucement
        for (const objet of [...this.objets.alliee, ...this.objets.ennemie]) {
            if (objet.userData.flotte) objet.position.y = 0.25 + Math.sin(t * 1.5 + objet.position.x) * 0.04;
        }

        // Impacts : une sphère qui grossit et s'efface en 0,7 s
        this.animations = this.animations.filter((anim) => {
            const avancement = (t - anim.debut) / 0.7;
            if (avancement >= 1) {
                anim.grille.remove(anim.mesh);
                return false;
            }
            anim.mesh.scale.setScalar(0.3 + avancement * 1.6);
            anim.mesh.material.opacity = 1 - avancement;
            return true;
        });
        this.controles.update();
        this.renderer.render(this.scene, this.camera);
    }

    /* ------------------------- Objets du jeu ------------------------- */

    /**
     * Ajoute un bateau de `taille` cases, à partir de la case (x, y).
     * allie = true : navire d'un coéquipier (couleur bleutée), en mode équipe.
     */
    ajouterNavire(nomGrille, x, y, taille, orientation, coule = false, allie = false) {
        const navire = new THREE.Group();
        const materiau = new THREE.MeshStandardMaterial({
            color: coule ? COULEURS.coule : allie ? COULEURS.navireAllie : COULEURS.navire,
            metalness: 0.6,
            roughness: 0.4,
        });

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

        if (coule) {
            // Un navire coulé s'enfonce et penche
            navire.position.y = 0.05;
            navire.rotation.z = 0.15;
        } else {
            navire.userData.flotte = true; // seuls les navires à flot bougent avec la houle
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
        caisse.userData.flotte = true; // elle flotte aussi
        this.grilles[nomGrille].add(caisse);
        this.objets[nomGrille].push(caisse);
        return caisse;
    }

    /** Supprime tous les objets posés sur une grille (navires, caisses, marqueurs). */
    viderGrille(nomGrille) {
        [...this.objets[nomGrille], ...this.marqueurs[nomGrille]].forEach((o) => this.grilles[nomGrille].remove(o));
        this.objets[nomGrille] = [];
        this.marqueurs[nomGrille] = [];
    }

    /**
     * Pion posé sur une case après un tir.
     *  - rate   : petit pion blanc
     *  - touche / coule : boule rouge lumineuse, posée au-dessus du navire
     *  - caisse : pion doré
     *  - revele_occupe / revele_vide : case colorée par un sonar ou des éclaireurs
     */
    ajouterMarqueur(nomGrille, x, y, type) {
        let mesh;
        if (type === 'brouille') {
            // Brouillage radar : résultat inconnu, on affiche un « ? » violet au-dessus de la case
            mesh = creerTexte('?', '#c084fc');
            mesh.scale.setScalar(0.9);
            mesh.position.set(x, 0.6, y);
        } else if (type === 'revele_occupe' || type === 'revele_vide') {
            mesh = new THREE.Mesh(FORMES.anneau, MATERIAUX[type]);
            mesh.rotation.x = -Math.PI / 2;
            mesh.position.set(x, 0.08, y);
        } else if (type === 'touche' || type === 'coule') {
            mesh = new THREE.Mesh(FORMES.boule, MATERIAUX.touche);
            mesh.position.set(x, 0.7, y);
        } else {
            mesh = new THREE.Mesh(FORMES.pion, type === 'caisse' ? MATERIAUX.caisse : MATERIAUX.rate);
            mesh.position.set(x, 0.25, y);
        }
        this.grilles[nomGrille].add(mesh);
        this.marqueurs[nomGrille].push(mesh);
    }

    /** Animation d'impact (explosion ou gerbe d'eau). */
    animerImpact(nomGrille, x, y, resultat) {
        const couleur = { rate: COULEURS.rate, caisse: COULEURS.caisse, brouille: 0xc084fc }[resultat] ?? 0xff8a3d;
        const mesh = new THREE.Mesh(
            new THREE.SphereGeometry(0.5, 16, 12),
            new THREE.MeshBasicMaterial({ color: couleur, transparent: true }),
        );
        mesh.position.set(x, 0.4, y);
        this.grilles[nomGrille].add(mesh);
        this.animations.push({ mesh, grille: this.grilles[nomGrille], debut: this.horloge.getElapsed() });
    }

    /** Colore une liste de cases (aperçu du placement). */
    surligner(nomGrille, cases, couleur) {
        this.grilles.alliee.reinitialiserCouleurs();
        this.grilles.ennemie.reinitialiserCouleurs();
        cases.forEach(([x, y]) => this.grilles[nomGrille].colorer(x, y, couleur));
    }
}

/** Crée un petit texte 2D toujours tourné vers la caméra (un Sprite avec une texture dessinée dans un canvas). */
function creerTexte(texte, couleur = '#7f9ab8') {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 64;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = couleur;
    ctx.font = 'bold 40px sans-serif';
    ctx.textAlign = 'center';
    ctx.textBaseline = 'middle';
    ctx.fillText(texte, 32, 34);

    const sprite = new THREE.Sprite(new THREE.SpriteMaterial({ map: new THREE.CanvasTexture(canvas) }));
    sprite.scale.setScalar(0.6);
    return sprite;
}
