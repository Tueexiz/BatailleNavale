/**
 * FlotteEnMer : le décor 3D de l'accueil, de la connexion et des écrans de fin.
 * Une flotte au mouillage, et un mot géant planté dans la mer, qui change selon le choix du joueur.
 */
import * as THREE from 'three';
import gsap from 'gsap';
import { Mer, hauteurEau } from './Mer';
import { Lettres } from './Lettres';
import { Navire3D } from './Flotte3D';
import { Effets3D } from './Effets3D';

/** Le joueur a demandé moins d'animations dans son système (accessibilité) ? */
const CALME = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const SOLEIL = new THREE.Vector3(-0.62, 0.5, 0.5).normalize(); // derrière nous : il éclaire les lettres
const POLICE = 'https://fonts.bunny.net/archivo-black/files/archivo-black-latin-400-normal.woff';

// x et z = le milieu du navire ; derive = son angle quand la flotte a perdu
const FORMATION = [
    { nom: 'Cuirassé', taille: 4, x: 2, z: 1.5, derive: 0.5 },
    { nom: 'Porte-avions', taille: 5, x: -2.5, z: -3.5, derive: -0.35 },
    { nom: 'Croiseur', taille: 3, x: 3.5, z: -2.5, derive: 0.9 },
    { nom: 'Torpilleur', taille: 2, x: -5.2, z: -2.5, derive: -0.7 },
    { nom: 'Sous-marin', taille: 3, x: -1.5, z: 3, derive: 0.2 },
];

// D'où on regarde (oeil) et ce qu'on regarde (cible)
const VUES = {
    depart: { oeil: [0, 0.25, 9], cible: [0, 0.6, -6] },
    accueil: { oeil: [0, 2.1, 10.4], cible: [0, 1.35, -6] },
    ia: { oeil: [3.6, 1.5, 9], cible: [0.6, 1.5, -6] },
    duel: { oeil: [-4.2, 1.2, 8.6], cible: [-0.4, 1.5, -6] },
    equipe: { oeil: [0, 4.6, 11.4], cible: [0, 0.7, -6] },
    connexion: { oeil: [0, 2.4, 15], cible: [0, 1.2, -6] }, // plus loin : le formulaire prend la gauche
    decollage: { oeil: [-4.6, 8.6, 11.2], cible: [0, -0.4, 0] },
    // Boutique et règles : on s'approche d'un navire, le mot reste visible derrière
    'Porte-avions': { oeil: [-2.6, 1.5, 7.4], cible: [-1.1, 0.55, -6] },
    Cuirassé: { oeil: [3.4, 1.3, 8], cible: [0.9, 0.5, -6] },
    Croiseur: { oeil: [7.6, 1.5, 4.6], cible: [1.6, 0.6, -6] },
    'Sous-marin': { oeil: [-3.8, 1.6, 9.8], cible: [-0.2, 0.5, -5] },
    Torpilleur: { oeil: [-5, 1.5, 8.4], cible: [-1.2, 0.9, -6] },
    page: { oeil: [0, 2.3, 12.5], cible: [0, -1.3, -6] }, // le mot en haut, la place des panneaux en bas
    fin: { oeil: [1.6, 1.9, 9.4], cible: [0.2, -0.5, -6] },
};

export class FlotteEnMer {
    /**
     * @param {HTMLElement} conteneur
     * @param {object} options
     *   vue      : vue de départ (voir VUES)
     *   mot      : lignes du mot géant, ex. ['BATAILLE', 'NAVALE']
     *   coulee   : true = la flotte a perdu (épaves en feu)
     *   hauteurMot : hauteur maximale du mot (moins haut s'il partage l'écran avec du texte)
     *   decalage : fonction → { x, y }, part de l'écran dont on pousse l'image (pour laisser la place au texte)
     */
    constructor(conteneur, { vue = 'accueil', mot = [], coulee = false, hauteurMot = 6, decalage = () => ({ x: 0, y: 0 }) } = {}) {
        this.conteneur = conteneur;
        this.decalage = decalage;
        this.souris = new THREE.Vector2(); // position de la souris, de -0.5 à +0.5
        this.regard = new THREE.Vector2(); // la même, mais adoucie

        this.scene = new THREE.Scene();
        this.camera = new THREE.PerspectiveCamera(38, 1, 0.1, 3000);
        this.renderer = new THREE.WebGLRenderer({ antialias: true, powerPreference: 'high-performance' });
        this.renderer.setPixelRatio(Math.min(window.devicePixelRatio, 1.5));
        this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
        this.renderer.shadowMap.enabled = true;
        conteneur.appendChild(this.renderer.domElement);

        this.mer = new Mer(this.scene, this.renderer, { soleil: SOLEIL });
        this.lettres = new Lettres({ scene: this.scene, renderer: this.renderer, uniforms: this.mer.uniforms }, { hauteurMax: hauteurMot });
        this.effets = new Effets3D(this.scene);
        this.#installerSoleil();
        this.#installerFlotte(coulee);

        // `vue` contient les 6 nombres que GSAP anime ; #animer les recopie dans la caméra
        gsap.ticker.lagSmoothing(0); // une image lente ne ralentit pas l'animation
        this.vue = this.#nombres('depart');
        this.viser(vue, 3.4);
        this.lettres.charger(POLICE)
            .then(() => this.ecrire(this.mot ?? mot))
            .catch((e) => console.warn('Police des lettres 3D indisponible', e));

        this.#redimensionner();
        new ResizeObserver(() => this.#redimensionner()).observe(conteneur);
        window.addEventListener('pointermove', (e) => {
            this.souris.set(e.clientX / window.innerWidth - 0.5, e.clientY / window.innerHeight - 0.5);
        });

        this.horloge = new THREE.Timer();
        this.mesure = { images: 0, duree: 0 };
        this.renderer.setAnimationLoop((temps) => this.#animer(temps));
    }

    #installerSoleil() {
        const soleil = new THREE.DirectionalLight(0xfff0dc, 3);
        soleil.position.copy(SOLEIL).multiplyScalar(30);
        soleil.castShadow = true;
        soleil.shadow.mapSize.set(2048, 2048);
        soleil.shadow.normalBias = 0.02;
        Object.assign(soleil.shadow.camera, { left: -14, right: 14, top: 14, bottom: -14, far: 70 });
        this.scene.add(soleil);
    }

    #installerFlotte(coulee) {
        this.groupe = new THREE.Group();
        this.scene.add(this.groupe);
        this.navires = FORMATION.map((place) => {
            const navire = this.#creerNavire(place, { coule: coulee });
            if (coulee) {
                const { x, z, derive } = place;
                navire.rotation.y = navire.but.angle = derive;
                this.effets.foyers.push({ position: new THREE.Vector3(x - 0.3, 0, z), force: 1.8 }, { position: new THREE.Vector3(x + 0.35, 0, z), force: 1 });
            }
            return navire;
        });
    }

    #creerNavire({ nom, taille, x, z }, { bateau = null, coule = false } = {}) {
        // Navire3D attend la première case du navire : on recule d'une demi-longueur
        const debout = nom === 'Sous-marin';
        const recul = (taille - 1) / 2;
        const navire = new Navire3D(
            { nom, bateau, taille, x: debout ? x : x - recul, y: debout ? z - recul : z, orientation: debout ? 'V' : 'H' },
            { coule },
        );
        this.groupe.add(navire);
        return navire;
    }

    /** Boutique : le navire regardé prend le modèle du bateau vendu ; tous les autres, celui de base. */
    habiller(nom, bateau = null) {
        this.navires.forEach((ancien, i) => {
            const voulu = FORMATION[i].nom === nom ? bateau : null;
            if (ancien.navire.bateau === voulu) return;
            this.groupe.remove(ancien);
            this.navires[i] = this.#creerNavire(FORMATION[i], { bateau: voulu });
        });
    }

    #nombres(nom) {
        const { oeil, cible } = VUES[nom];
        return { ox: oeil[0], oy: oeil[1], oz: oeil[2], cx: cible[0], cy: cible[1], cz: cible[2] };
    }

    /** Déplace la caméra vers une autre vue. `overwrite` : un nouveau déplacement remplace l'ancien. */
    viser(nom, duree = 2.2, ease = 'expo.out') {
        gsap.to(this.vue, { ...this.#nombres(nom), duration: CALME ? 0 : duree, ease, overwrite: true });
    }

    /** Le mot actuel coule, le nouveau surgit. */
    ecrire(lignes) {
        this.mot = lignes; // retenu si la police n'est pas encore là
        this.lettres.montrer(lignes, CALME);
    }

    #redimensionner() {
        const { clientWidth: largeur, clientHeight: hauteur } = this.conteneur;
        if (!largeur || !hauteur) return;
        this.camera.aspect = largeur / hauteur;
        this.camera.fov = largeur < hauteur ? 62 : 38; // écran en hauteur (téléphone) : angle plus grand
        const { x, y } = this.decalage();
        this.camera.setViewOffset(largeur, hauteur, -x * largeur, -y * hauteur, largeur, hauteur);
        this.renderer.setSize(largeur, hauteur);
        this.effets.redimensionner(hauteur * this.renderer.getPixelRatio(), this.camera.fov);
    }

    #animer(temps) {
        this.horloge.update(temps);
        const delta = Math.min(this.horloge.getDelta(), 0.1);
        const t = CALME ? 4 : this.horloge.getElapsed();

        this.navires.forEach((n) => n.animer(t, delta));
        this.mer.animer(t, this.navires);
        this.effets.foyers.forEach(({ position }) => (position.y = hauteurEau(position.x, position.z, t) + 0.15));
        this.effets.animer(this.horloge.getElapsed(), delta, t);
        this.#placerCamera(delta);
        this.lettres.animer();
        this.renderer.render(this.scene, this.camera);
        this.#surveillerVitesse(delta);
    }

    /** La vue choisie + un peu de la souris. Écran étroit : on recule, pour garder le mot entier. */
    #placerCamera(delta) {
        if (!CALME) this.regard.lerp(this.souris, 1 - Math.exp(-delta * 2.5));
        const { vue: v, camera } = this;
        const cible = new THREE.Vector3(v.cx, v.cy, v.cz);
        const ecart = new THREE.Vector3(v.ox + this.regard.x * 1.4, Math.max(0.25, v.oy - this.regard.y * 0.7), v.oz).sub(cible);
        const recul = camera.aspect < 1 ? THREE.MathUtils.clamp(0.93 / camera.aspect, 1, 2) : Math.max(1, 1.6 / camera.aspect);
        camera.position.copy(cible).addScaledVector(ecart, recul);
        camera.lookAt(cible);
    }

    /** Ordinateur lent : on baisse la résolution une fois. */
    #surveillerVitesse(delta) {
        const m = this.mesure;
        m.images++;
        m.duree += delta;
        if (m.images < 90) return;
        if (m.duree / 90 > 1 / 32 && document.visibilityState === 'visible') {
            this.renderer.setPixelRatio(0.8);
            this.#redimensionner();
        }
        m.images = m.duree = 0;
    }
}
