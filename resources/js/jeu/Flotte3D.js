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
// Le joueur a demandé moins d'animations : pas de naufrage spectaculaire
const CALME = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const { smoothstep, smootherstep } = THREE.MathUtils;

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

/** Demande des modèles à l'avance (placement : les navires ne sont pas encore sur la grille). */
export function precharger(fichiers) {
    fichiers.forEach((fichier) => chargerModele(fichier).catch(() => {})); // l'erreur s'affichera quand on s'en servira
}

/** Attend tous les modèles demandés jusqu'ici. suivi(part) : 0 → 1. */
export async function modelesArrives(suivi = () => {}) {
    const liste = [...modeles.values()];
    let arrives = 0;
    await Promise.allSettled(liste.map((modele) => modele.finally(() => suivi(++arrives / liste.length))));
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

        this.leger = leger;
        if (coule) this.#mettreALEau();

        poserModele(this.corps, fichierNavire(navire) + (leger ? '-leger' : ''), this.aspect)
            .then((modele) => {
                modele.traverse((o) => {
                    const genre = /^(Tourelle|Radar|Drapeau|Marin)_/.exec(o.name)?.[1];
                    if (genre) this.mobiles.push({ o, genre, base: o.rotation.y, haut: o.position.y });
                });
                this.modele = modele;
                this.tourelles = this.mobiles.filter((m) => m.genre === 'Tourelle').map(decrireTourelle).filter(Boolean);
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
        this.#mettreALEau();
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
        this.naufrages?.forEach((n, i) => {
            // Les matelots dans leur bouée montent et descendent avec l'eau
            const { x, z } = n.getWorldPosition(new THREE.Vector3());
            n.position.y = hauteurEau(x, z, temps) - 0.35 * (1 - smoothstep(this.naufrage, 0.45, 0.6));
            n.rotation.set(Math.sin(temps * 1.7 + i) * 0.1, n.rotation.y + delta * 0.15, Math.cos(temps * 1.3 + i) * 0.1);
            n.visible = this.naufrage > 0.45;
        });
        if (this.coule) {
            this.naufrage = Math.min(1, this.naufrage + delta / DUREE_NAUFRAGE);
            this.#sombrer(this.naufrage);
            return;
        }
        this.#animerMobiles(temps + this.phase, delta);
    }

    /** Le navire quitte sa position de flottaison pour sa pose d'épave. p : 0 → 1. */
    #sombrer(p) {
        const { corps } = this;
        const { taille } = this.navire;
        const q = smootherstep(p, 0, 1);
        corps.position.y -= (0.1 + 0.034 * taille) * q;
        corps.rotation.x += 0.38 * q; // se couche sur le côté
        corps.rotation.z -= (0.16 * q) / taille; // pique du nez
        if (p === 1 || CALME) return;
        // Un choc, la proue se dresse, puis tout glisse sous l'eau et remonte un peu
        const choc = Math.exp(-p * 26) * Math.sin(p * 190);
        const dresse = smootherstep(p, 0.08, 0.42) * (1 - smootherstep(p, 0.55, 0.9));
        const plonge = smootherstep(p, 0.42, 0.68) * (1 - smootherstep(p, 0.72, 1));
        corps.rotation.x += choc * 0.16;
        corps.rotation.z += dresse * (0.16 + 0.62 / taille);
        corps.position.y -= dresse * 0.1 + plonge * 0.22;
    }

    /** Deux matelots sautent à l'eau, chacun dans sa bouée, contre la coque. */
    #mettreALEau() {
        if (this.leger) return;
        const demi = (this.navire.taille - 1) / 2;
        this.naufrages = [[-0.55 * demi - 0.1, 0.4], [0.5 * demi + 0.15, -0.4]].map(([x, z]) => {
            const matelot = new THREE.Group();
            matelot.position.set(x, 0, z);
            matelot.rotation.y = x * 3;
            matelot.visible = false;
            matelot.scale.setScalar(1.15);
            poserModele(matelot, 'naufrage').catch((e) => console.error('Modèle 3D introuvable', e));
            this.add(matelot);
            return matelot;
        });
    }

    /** Tourelles, radars, drapeaux et équipage. */
    #animerMobiles(t, delta) {
        const vite = 1 - Math.exp(-delta * 9);
        const enJoue = new Map((this.visee ?? []).map((v) => [v.tourelle.o, v]));
        for (const { o, genre, base, haut } of this.mobiles) {
            if (genre === 'Radar') o.rotation.y = t * 1.3;
            else if (genre === 'Drapeau') {
                o.rotation.y = base + Math.sin(t * 3.1) * 0.22 + Math.sin(t * 7.3) * 0.08;
                o.scale.z = 1 + Math.sin(t * 5.7) * 0.5;
            } else if (genre === 'Marin') {
                o.position.y = haut + Math.abs(Math.sin(t * 4.2 + haut * 90)) * 0.028;
                o.rotation.y = base + Math.sin(t * 0.9 + haut * 50) * 0.7;
            } else {
                const but = enJoue.get(o)?.angle ?? base + Math.sin(t * 0.3) * 0.25;
                o.rotation.y += (but - o.rotation.y) * vite;
            }
        }
        for (const tourelle of this.tourelles ?? []) {
            tourelle.recul = Math.max(0, tourelle.recul - delta * 1.8);
            const hausse = enJoue.has(tourelle.o) ? 0.34 : 0;
            const { canon, sens } = tourelle;
            canon.rotation.z += (sens * hausse - canon.rotation.z) * vite;
            canon.position.x = tourelle.x - sens * tourelle.course * tourelle.recul ** 2;
        }
    }

    /**
     * Braque sur `cible` (point du monde) les tourelles qui peuvent la voir.
     * @returns {boolean} false si ce navire n'a pas de canon prêt (modèle léger, coulé, pas encore chargé)
     */
    viser(cible) {
        if (this.coule || !this.tourelles?.length) return false;
        const ici = this.getWorldPosition(new THREE.Vector3());
        const cap = Math.atan2(-(cible.z - ici.z), cible.x - ici.x) - this.rotation.y;
        const visees = this.tourelles.map((tourelle) => {
            const brut = cap - (tourelle.sens < 0 ? Math.PI : 0);
            const angle = Math.atan2(Math.sin(brut), Math.cos(brut)); // entre -180° et 180° : le plus court chemin
            return { tourelle, angle };
        }).sort((a, b) => Math.abs(a.angle) - Math.abs(b.angle));
        // Au-delà de 115°, le canon tirerait à travers son propre bateau : on ne garde alors que la mieux placée
        this.visee = visees.filter((v, i) => !i || Math.abs(v.angle) < 2);
        return true;
    }

    /** Feu ! Les canons de `nombre` tourelles reculent. Renvoie, pour chacune, d'où part l'obus et dans quel sens. */
    tirer(nombre = 1) {
        this.updateWorldMatrix(true, true);
        return this.visee.slice(0, nombre).map(({ tourelle }) => {
            const { canon, bouts } = tourelle;
            tourelle.recul = 1;
            const tubes = bouts.map((b) => canon.localToWorld(b.clone()));
            const sens = canon.localToWorld(new THREE.Vector3(tourelle.sens, 0, 0)).sub(canon.localToWorld(new THREE.Vector3())).normalize();
            return { position: tubes[0], tubes, sens };
        });
    }

    /** Fin du tir : les tourelles reprennent leur veille. */
    relacher() {
        this.visee = null;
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

/** Une tourelle dont le canon est un objet à part (Canon_X) : il peut se lever et reculer. */
function decrireTourelle({ o }) {
    const canon = o.children.find((e) => e.name.startsWith('Canon_'));
    if (!canon) return null; // flotte d'origine : tourelle d'un seul bloc
    canon.geometry.computeBoundingBox();
    const { min, max } = canon.geometry.boundingBox;
    const sens = max.x > -min.x ? 1 : -1; // vers la proue ou vers la poupe
    const [x, y] = [sens > 0 ? max.x : min.x, (min.y + max.y) / 2];
    const largeur = max.z - min.z;
    const longueur = max.x - min.x;
    // Deux tubes si la pièce est large : un point de départ pour chacun
    const bouts = largeur > longueur * 0.35 ? [max.z - largeur * 0.22, min.z + largeur * 0.22] : [0];
    return { o, canon, sens, x: canon.position.x, recul: 0, course: longueur * 0.3, bouts: bouts.map((z) => new THREE.Vector3(x, y, z)) };
}
