/**
 * Les navires en 3D : chargement des modèles (faits dans Blender, voir scripts/blender/),
 * puis vagues, radars, tourelles et naufrage.
 *
 * Un modèle n'est téléchargé qu'UNE fois. Ensuite on le clone : les copies partagent
 * la même géométrie et les mêmes textures, donc 80 navires ne coûtent presque rien en mémoire.
 */
import * as THREE from 'three';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';
import { DRACOLoader } from 'three/addons/loaders/DRACOLoader.js';
import { hauteurEau } from './Mer';
import { fichierNavire } from './modeles';

const DUREE_NAUFRAGE = 4.5; // secondes

// Draco : compression des modèles (5 fois plus légers), décompressés dans le navigateur
const chargeur = new GLTFLoader().setDRACOLoader(new DRACOLoader());
const modeles = new Map(); // fichier → Promise du modèle
const materiaux = new Map(); // matériaux repeints (allié, coulé), partagés eux aussi

function chargerModele(fichier) {
    if (!modeles.has(fichier)) {
        modeles.set(fichier, chargeur.loadAsync(`/modeles/${fichier}.glb`).then((gltf) => gltf.scene));
    }
    return modeles.get(fichier);
}

/** Variante d'un matériau : bleutée (coéquipier) ou noircie par le feu (coulé). */
function repeindre(materiau, aspect) {
    if (aspect === 'normal') return materiau;
    const cle = materiau.uuid + aspect;
    if (!materiaux.has(cle)) {
        const copie = materiau.clone();
        if (aspect === 'allie') copie.color.multiply(new THREE.Color(0.55, 0.85, 1.6));
        else copie.color.multiplyScalar(0.5);
        materiaux.set(cle, copie);
    }
    return materiaux.get(cle);
}

/** Copie d'un modèle, ajoutée dans `parent` dès que le téléchargement est fini. */
export async function poserModele(parent, fichier, aspect = 'normal') {
    const modele = (await chargerModele(fichier)).clone();
    modele.traverse((o) => {
        if (!o.isMesh) return;
        o.castShadow = o.receiveShadow = true;
        o.userData.materiauOriginal = o.material;
        o.material = repeindre(o.material, aspect);
        // Dessiné une fois même hors de l'écran : il est envoyé à la carte graphique dès maintenant,
        // pas au moment où la caméra se tourne vers lui (ça faisait une saccade).
        o.frustumCulled = false;
        o.onAfterRender = () => {
            o.frustumCulled = true;
            o.onAfterRender = () => {};
        };
    });
    parent.add(modele);
    return modele;
}

/**
 * Un navire posé sur une grille. Le groupe extérieur donne la position et l'orientation ;
 * le groupe intérieur (`corps`) suit les vagues et coule.
 */
export class Navire3D extends THREE.Group {
    /**
     * @param {{nom, taille, x, y, orientation}} navire
     * @param {{allie?: boolean, coule?: boolean, leger?: boolean}} options  leger : modèle simplifié (grandes parties)
     */
    constructor(navire, { allie = false, coule = false, leger = false } = {}) {
        super();
        this.navire = navire;
        this.corps = new THREE.Group();
        this.add(this.corps);
        this.mobiles = []; // tourelles et radars
        this.phase = navire.x * 1.7 + navire.y * 2.3; // pour que les tourelles ne tournent pas toutes ensemble
        this.naufrage = coule ? 1 : 0; // 0 = à flot, 1 = coulé
        this.aspect = coule ? 'coule' : allie ? 'allie' : 'normal';

        // Le modèle est fait à l'horizontale, proue vers la droite ; vertical = un quart de tour
        this.#viserCase(navire);
        this.position.copy(this.but.position);
        this.rotation.y = this.but.angle;

        poserModele(this.corps, fichierNavire(navire) + (leger ? '-leger' : ''), this.aspect)
            .then((modele) => {
                modele.traverse((o) => {
                    if (/^(Tourelle|Radar)_/.test(o.name)) this.mobiles.push({ o, base: o.rotation.y, radar: o.name.startsWith('Radar') });
                });
                this.modele = modele;
                // Taille de la coque : Mer.js s'en sert pour l'écume et l'ombre
                const coque = new THREE.Box3().setFromObject(modele.clone()).getSize(new THREE.Vector3());
                this.demiLongueur = coque.x / 2;
                this.demiLargeur = coque.z / 2;
                this.#peindre();
            })
            .catch((e) => console.error('Modèle 3D introuvable', e));
    }

    /** Calcule où le navire doit aller (`but`) d'après sa case et son orientation. */
    #viserCase({ x, y, taille, orientation }, hauteur = 0) {
        const milieu = (taille - 1) / 2;
        const horizontal = orientation === 'H';
        this.but = {
            position: new THREE.Vector3(x + (horizontal ? milieu : 0), hauteur, y + (horizontal ? 0 : milieu)),
            angle: horizontal ? 0 : Math.PI / 2,
        };
    }

    /** Placement : le navire glisse vers sa nouvelle case. porte = true : soulevé au-dessus de l'eau. */
    deplacer(navire, porte = false) {
        this.navire = navire;
        this.porte = porte;
        this.#viserCase(navire, porte ? 0.35 : 0);
    }

    get coule() {
        return this.naufrage > 0;
    }

    /** Lance le naufrage (le navire noircit, se couche et s'enfonce). */
    couler() {
        if (this.coule) return;
        this.naufrage = 0.0001;
        this.aspect = 'coule';
        this.#peindre();
    }

    #peindre() {
        this.modele?.traverse((o) => {
            if (o.isMesh) o.material = repeindre(o.userData.materiauOriginal, this.aspect);
        });
    }

    /** Appelé à chaque image. `temps` = secondes depuis le début, `delta` = depuis l'image précédente. */
    animer(temps, delta) {
        const { corps } = this;
        // On parcourt à chaque image une part du chemin restant : rapide au début, doux à l'arrivée
        const part = 1 - Math.exp(-delta * 16);
        this.position.lerp(this.but.position, part);
        this.rotation.y += (this.but.angle - this.rotation.y) * part;

        this.#flotter(temps);
        if (this.coule) {
            this.naufrage = Math.min(1, this.naufrage + delta / DUREE_NAUFRAGE);
            const p = THREE.MathUtils.smootherstep(this.naufrage, 0, 1);
            corps.position.y -= (0.03 + 0.018 * this.navire.taille) * p;
            corps.rotation.x += 0.38 * p; // se couche sur le côté
            corps.rotation.z -= (0.16 * p) / this.navire.taille; // pique du nez
            return;
        }
        const t = temps + this.phase;
        for (const { o, base, radar } of this.mobiles) {
            o.rotation.y = radar ? t * 1.3 : base + Math.sin(t * 0.3) * 0.25;
        }
    }

    /** Mesure l'eau sous la proue, la poupe et les deux bords : le navire monte, pique et roule avec elle. */
    #flotter(temps) {
        const c = Math.cos(this.rotation.y), s = Math.sin(this.rotation.y);
        const x = this.position.x + (this.parent?.position.x ?? 0);
        const z = this.position.z + (this.parent?.position.z ?? 0);
        const L = this.navire.taille * 0.33, l = this.demiLargeur ?? 0.2;
        const eau = (avant, cote) => hauteurEau(x + c * avant + s * cote, z - s * avant + c * cote, temps);
        const proue = eau(L, 0), poupe = eau(-L, 0), babord = eau(0, -l), tribord = eau(0, l);
        this.corps.position.y = (proue + poupe + babord + tribord + eau(0, 0)) / 5;
        this.corps.rotation.z = Math.atan2(proue - poupe, 2 * L); // tangage
        this.corps.rotation.x = -Math.atan2(tribord - babord, 2 * l) * 0.55; // roulis, adouci
    }
}
