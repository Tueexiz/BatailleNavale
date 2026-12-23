/**
 * La vie autour de la bataille : mouettes, dauphins, avion en patrouille, fumée des cheminées.
 * Décor seulement : rien ici ne dit quoi que ce soit sur la flotte ennemie.
 */
import * as THREE from 'three';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';
import { hauteurEau } from '../Mer';
import { poserModele } from '../Flotte3D';
import { fichierNavire } from '../modeles';
import { TEINTES } from './Bouffees';

const alea = (min, max) => min + Math.random() * (max - min);

// Haut des cheminées des modèles : [x, y, z] en cases (voir scripts/blender/flotte.py)
const CHEMINEES = {
    cuirasse: [[-0.11, 0.81, 0], [-0.37, 0.71, 0]],
    croiseur: [[-0.18, 0.64, 0]],
    torpilleur: [[-0.14, 0.5, 0]],
    'porte-avions': [[0.05, 0.86, 0.335]],
};
Object.assign(CHEMINEES, { mistral: CHEMINEES.torpilleur, tempete: CHEMINEES.croiseur, colosse: CHEMINEES.cuirasse, titan: CHEMINEES['porte-avions'] });

export class Vie {
    /** @param {Scene3D} jeu */
    constructor(jeu) {
        this.jeu = jeu;
        this.groupe = new THREE.Group();
        jeu.scene.add(this.groupe);
        this.mouettes = Array.from({ length: 6 }, (_, i) => this.#creerMouette(i));
        this.dauphins = [0, 1].map(() => this.#poser('dauphin', 1.7));
        this.avion = this.#poser('avion', 1.5);
        this.prochainSaut = 3;
        this.saut = null;
    }

    #poser(fichier, taille) {
        const groupe = new THREE.Group();
        groupe.visible = false;
        groupe.scale.setScalar(taille);
        poserModele(groupe, fichier).then((m) => (groupe.modele = m)).catch((e) => console.error('Modèle 3D introuvable', e));
        this.groupe.add(groupe);
        return groupe;
    }

    #creerMouette(i) {
        const mouette = new THREE.Group().add(new THREE.Mesh(FORME_CORPS, PLUMES));
        mouette.ailes = [1, -1].map((cote) => {
            const aile = new THREE.Mesh(FORME_AILE, PLUMES);
            aile.scale.z = cote;
            mouette.add(aile);
            return aile;
        });
        mouette.rotation.order = 'YXZ';
        mouette.scale.setScalar(0.68);
        Object.assign(mouette, { rayon: alea(3.2, 6.5), hauteur: alea(2.2, 3.6), vitesse: alea(0.22, 0.34) * (i % 2 ? 1 : -1), phase: i * 2.4 });
        this.groupe.add(mouette);
        return mouette;
    }

    animer(temps, delta) {
        const { jeu } = this;
        const centre = jeu.grilles[jeu.vue === 'ennemie' ? 'ennemie' : 'alliee'].position;
        this.#voler(temps, new THREE.Vector3(centre.x + jeu.taille / 2, 0, centre.z + jeu.taille / 2));
        this.#patrouiller(temps, delta);
        this.#fumer(delta);
        if (!jeu.enCinema) this.#sauter(temps, centre);
        else this.prochainSaut = temps + 6; // pas de dauphin au milieu du film
    }

    /** Les mouettes tournent autour de la grille regardée, tantôt en battant des ailes, tantôt en planant. */
    #voler(temps, centre) {
        this.milieu = this.milieu?.lerp(centre, 0.01) ?? centre;
        for (const m of this.mouettes) {
            const a = temps * m.vitesse + m.phase;
            const r = m.rayon + Math.sin(temps * 0.31 + m.phase) * 0.8;
            m.position.set(this.milieu.x + Math.cos(a) * r, m.hauteur + Math.sin(temps * 0.7 + m.phase) * 0.3, this.milieu.z + Math.sin(a) * r);
            const sens = Math.sign(m.vitesse);
            m.rotation.set(sens * 0.35, Math.atan2(-Math.cos(a) * sens, -Math.sin(a) * sens), 0);
            const bat = THREE.MathUtils.smoothstep(Math.sin(temps * 0.6 + m.phase * 3), -0.3, 0.3);
            const angle = 0.12 + Math.sin(temps * 11 + m.phase) * 0.62 * bat;
            m.ailes[0].rotation.x = -angle;
            m.ailes[1].rotation.x = angle;
        }
    }

    /** Tant que mon porte-avions est à flot, un de ses avions tourne au-dessus de lui. */
    #patrouiller(temps, delta) {
        const base = [...this.jeu.navires.alliee.values()].find((n) => n.navire.nom === 'Porte-avions' && !n.coule && n.modele);
        this.avion.visible = Boolean(base) && !this.jeu.enCinema; // il passerait devant le titre du film
        if (!this.avion.visible) return;
        const a = temps * 0.62;
        const lieu = base.getWorldPosition(new THREE.Vector3());
        this.avion.position.set(lieu.x + Math.cos(a) * 3.1, 2.1 + Math.sin(temps * 0.8) * 0.15, lieu.z + Math.sin(a) * 3.1);
        this.avion.rotation.y = Math.atan2(-Math.cos(a), -Math.sin(a));
        if (!this.avion.modele) return;
        this.avion.modele.rotation.x = 0.5; // penché dans le virage
        const helice = this.avion.modele.getObjectByName('Helice_1');
        if (helice) helice.rotation.x = temps * 45;
        if (Math.random() < delta * 9) {
            this.jeu.effets.anime.fumees.emettre(this.avion.position, new THREE.Vector3(), { vie: 1.1, taille: [0.045, 0.015], ...TEINTES.vapeur, trous: 0.4 });
        }
    }

    /** Petites bouffées claires au-dessus des cheminées de ma flotte. */
    #fumer(delta) {
        for (const n of this.jeu.navires.alliee.values()) {
            if (n.coule || !n.modele) continue;
            for (const c of CHEMINEES[fichierNavire(n.navire)] ?? []) {
                if (Math.random() > delta * 2.2) continue;
                this.jeu.effets.anime.fumees.emettre(n.corps.localToWorld(new THREE.Vector3(...c)), new THREE.Vector3(alea(0.12, 0.22), alea(0.28, 0.4), alea(-0.04, 0.04)), {
                    vie: alea(1.3, 1.9), taille: [alea(0.055, 0.075), alea(0.1, 0.14)], ...TEINTES.vapeur, trous: 0.35,
                });
            }
        }
    }

    /** De temps en temps, deux dauphins sautent trois fois de suite le long de la grille. */
    #sauter(temps, centre) {
        const { taille, effets } = this.jeu;
        if (!this.saut) {
            this.dauphins.forEach((d) => (d.visible = false));
            if (temps < this.prochainSaut) return;
            const sens = Math.random() < 0.5 ? 1 : -1;
            this.saut = {
                debut: temps, sens, mouille: [],
                x: centre.x + taille / 2 - sens * alea(0.5, 3.5),
                z: Math.random() < 0.6 ? centre.z - 2.1 : centre.z + taille + 0.7,
            };
        }
        const { debut, sens, x, z, mouille } = this.saut;
        this.dauphins.forEach((dauphin, i) => {
            const t = (temps - debut) / 0.95 - i * 0.35;
            const numero = Math.floor(t);
            const q = t - numero; // 0 → 1 pendant un saut
            dauphin.visible = t >= 0 && numero < 3;
            if (!dauphin.visible) return;
            const ici = new THREE.Vector3(x + sens * (t * 1.5), 0, z + i * 0.55);
            const eau = hauteurEau(ici.x, ici.z, temps);
            ici.y = eau - 0.22 + Math.sin(q * Math.PI) * 0.95;
            dauphin.position.copy(ici);
            dauphin.rotation.set(0, sens > 0 ? 0 : Math.PI, Math.cos(q * Math.PI) * 1.05);
            const etape = numero * 2 + (q > 0.88 ? 1 : 0);
            if (mouille[i] !== etape) {
                mouille[i] = etape;
                const surface = ici.clone().setY(eau);
                effets.anime.eclabousser(surface, 14, 0.7, [0.9, 2.2]);
                effets.onde(surface, 0xffffff, 0.45, 0.8);
            }
        });
        if (temps - debut > 3.4) {
            this.saut = null;
            this.prochainSaut = temps + alea(8, 15);
        }
    }
}

/* ---------------------------------------------------------------- Mouette, bec vers +X */

function peinte(forme, couleur) {
    const c = new THREE.Color(couleur);
    const points = forme.attributes.position.count;
    forme.setAttribute('color', new THREE.Float32BufferAttribute(Array.from({ length: points }, () => c.toArray()).flat(), 3));
    return forme;
}

const PLUMES = new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.8, side: THREE.DoubleSide });
const FORME_CORPS = mergeGeometries([
    peinte(new THREE.SphereGeometry(0.075, 12, 8).scale(2, 0.95, 1), '#ffffff'),
    peinte(new THREE.SphereGeometry(0.055, 10, 8).translate(0.15, 0.035, 0), '#ffffff'),
    peinte(new THREE.ConeGeometry(0.02, 0.07, 8).rotateZ(-Math.PI / 2).translate(0.23, 0.03, 0), '#f4a24e'),
    peinte(new THREE.SphereGeometry(0.05, 8, 6).scale(1.5, 0.25, 1).translate(-0.17, 0.01, 0), '#dfe8ea'),
]);
const FORME_AILE = mergeGeometries([
    peinte(new THREE.SphereGeometry(0.1, 10, 6).scale(0.75, 0.14, 1.5).translate(0.01, 0.02, 0.17), '#f3efe6'),
    peinte(new THREE.SphereGeometry(0.08, 10, 6).scale(0.65, 0.14, 1.7).translate(-0.03, 0.02, 0.38), '#a9c0cb'),
    peinte(new THREE.SphereGeometry(0.04, 8, 5).scale(0.8, 0.16, 1.5).translate(-0.05, 0.02, 0.51), '#16303f'),
]);
