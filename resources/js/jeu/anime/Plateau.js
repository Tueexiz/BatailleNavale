/**
 * La mise en scène d'un tir : quel navire tire, la petite vignette qui filme son canon,
 * et la caméra cinéma qui suit l'obus. Appelé par Scene3D.
 */
import * as THREE from 'three';

const HAUT = new THREE.Vector3(0, 1, 0);

/** Direction horizontale de a vers b. */
const vers = (a, b) => new THREE.Vector3(b.x - a.x, 0, b.z - a.z).normalize();

export class Vignette {
    constructor(conteneur) {
        this.conteneur = conteneur;
        this.camera = new THREE.PerspectiveCamera(42, 1.6, 0.05, 3000);
        this.cadre = document.createElement('div');
        this.cadre.className = 'vignette';
        this.cadre.setAttribute('aria-hidden', 'true');
        this.cadre.hidden = true;
        this.titre = this.cadre.appendChild(document.createElement('span'));
        conteneur.appendChild(this.cadre);
    }

    /** Filme `navire` de trois quarts arrière, dans le sens du tir. */
    ouvrir(navire, cible, { haut = 20, gauche = 20 } = {}) {
        const largeur = Math.min(270, this.conteneur.clientWidth * 0.44);
        this.zone = { x: gauche + 10, y: haut - 10, largeur, hauteur: largeur / 1.6 };
        this.titre.textContent = navire.navire.nom;
        Object.assign(this.cadre.style, { left: `${this.zone.x}px`, top: `${this.zone.y}px`, width: `${largeur}px`, height: `${this.zone.hauteur}px` });
        const canon = navire.visee[0].tourelle.canon.getWorldPosition(new THREE.Vector3());
        const sens = vers(canon, cible);
        const cote = HAUT.clone().cross(sens);
        this.camera.position.copy(canon).addScaledVector(sens, -0.95).addScaledVector(cote, 1.25).add(new THREE.Vector3(0, 0.6, 0));
        this.camera.lookAt(canon.clone().addScaledVector(sens, 0.6).add(new THREE.Vector3(0, 0.12, 0)));
        this.cadre.hidden = false;
    }

    fermer() {
        this.cadre.hidden = true;
    }

    /** Une deuxième image, dessinée dans un coin du même canvas. */
    dessiner(renderer, scene) {
        if (this.cadre.hidden) return;
        const { x, y, largeur, hauteur } = this.zone;
        const bord = 4; // l'épaisseur du cadre blanc
        const zone = [x + bord, this.conteneur.clientHeight - y - hauteur + bord, largeur - 2 * bord, hauteur - 2 * bord];
        renderer.setScissorTest(true);
        renderer.setScissor(...zone);
        renderer.setViewport(...zone);
        renderer.render(scene, this.camera);
        renderer.setScissorTest(false);
        renderer.setViewport(0, 0, this.conteneur.clientWidth, this.conteneur.clientHeight);
    }
}

/** Un travelling : la caméra glisse vers `position` en regardant `cible`. */
export class Travelling {
    constructor(camera, regard) {
        this.camera = camera;
        this.regard = regard.clone();
        this.position = camera.position.clone();
        this.cible = regard.clone();
        this.vitesse = 5;
    }

    /** Plan 1 : par-dessus l'épaule du canon. */
    derriere(canon, cible) {
        this.sens = vers(canon, cible);
        const cote = HAUT.clone().cross(this.sens);
        this.position.copy(canon).addScaledVector(this.sens, -2).addScaledVector(cote, 0.85).add(new THREE.Vector3(0, 0.85, 0));
        this.cible.copy(canon).addScaledVector(this.sens, 2.2).add(new THREE.Vector3(0, 0.35, 0));
    }

    /** Plan 2 : dans le sillage de l'obus, puis le regard glisse vers la case visée. */
    suivre(obus, arrivee, p) {
        this.vitesse = 9;
        this.sens ??= vers(obus, arrivee); // tir sans canon visible
        this.position.copy(obus).addScaledVector(this.sens, -2.1).add(new THREE.Vector3(0, 0.75, 0));
        this.position.y = Math.max(1.7, this.position.y);
        this.cible.lerpVectors(obus, arrivee, p * p);
    }

    /** Gros plan sur un navire qui sombre. */
    approcher(lieu, taille) {
        this.vitesse = 2.6;
        this.position.copy(lieu).add(new THREE.Vector3(-0.35 * taille, 0.75 + 0.22 * taille, 1.5 + 0.55 * taille));
        this.cible.copy(lieu).add(new THREE.Vector3(0, 0.15, 0));
    }

    animer(delta) {
        const part = 1 - Math.exp(-delta * this.vitesse);
        this.camera.position.lerp(this.position, part);
        this.regard.lerp(this.cible, part);
        this.camera.lookAt(this.regard);
    }
}

/**
 * Le navire de mon camp qui va tirer. Une arme spéciale nomme son navire ; sinon on en prend un au hasard.
 * @param {Navire3D[]} navires
 * @param {{nom?: string, allie?: boolean}} qui
 */
export function mettreEnJoue(navires, { nom, allie = false }, cible) {
    const candidats = navires.filter((n) => (n.aspect === 'allie') === allie && (!nom || n.navire.nom === nom));
    candidats.sort(() => Math.random() - 0.5);
    return candidats.find((n) => n.viser(cible)) ?? null;
}
