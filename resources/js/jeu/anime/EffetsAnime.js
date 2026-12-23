/**
 * Effets de tir en 3D façon film d'animation : obus, bouches à feu, explosions, gerbes d'eau, flammes,
 * et une animation par arme spéciale. Appelé par Effets3D.js, qui garde l'ancienne version de chaque effet.
 */
import * as THREE from 'three';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';
import { DIRECTION_SOLEIL, hauteurEau } from '../Mer';
import { poserModele } from '../Flotte3D';
import { Bouffees, TEINTES } from './Bouffees';
import { sons } from './Sons';

const alea = (min, max) => min + Math.random() * (max - min);
const vec = (x = 0, y = 0, z = 0) => new THREE.Vector3(x, y, z);
const hasard = (r) => vec(alea(-r, r), alea(-r, r), alea(-r, r));
const { lerp, smoothstep } = THREE.MathUtils;

export class EffetsAnime {
    constructor(effets, scene) {
        this.effets = effets;
        this.scene = scene;
        this.temps = 0;
        this.secousse = 0; // tremblement de la caméra (lu par Scene3D)
        this.fumees = new Bouffees(scene, { nombre: 420, detail: 5, soleil: DIRECTION_SOLEIL });
        this.gouttes = new Bouffees(scene, { nombre: 700, detail: 1, soleil: DIRECTION_SOLEIL });
        this.debris = new Debris(scene, this);
        this.flammes = new Flammes(scene);
        this.obus = creerObus();
        this.torpille = creerTorpille();
        this.eau = (x, z) => hauteurEau(x, z, this.temps);
    }

    /** @param {number} temps  l'heure de la mer */
    animer(temps, delta, foyers) {
        this.temps = temps;
        this.secousse = Math.max(0, this.secousse - delta * (0.6 + this.secousse * 5));
        this.fumees.animer(delta, this.eau);
        this.gouttes.animer(delta, this.eau);
        this.debris.animer(delta, this.eau);
        this.flammes.animer(temps, foyers);
        // Fumée des incendies : quelques bouffées sombres qui montent
        const chance = Math.min(1, 14 / Math.max(1, foyers.length)) * delta;
        for (const { position, force } of foyers) {
            if (Math.random() > 1.7 * chance * Math.min(1, force + 0.2)) continue;
            this.fumees.emettre(vec(position.x + alea(-0.08, 0.08), position.y + 0.35, position.z), vec(alea(0.1, 0.22), alea(0.4, 0.6), alea(-0.05, 0.05)), {
                vie: alea(1.8, 2.8), taille: [alea(0.12, 0.17), alea(0.24, 0.32)], ...TEINTES.fumee, trous: 0.4,
            });
        }
    }

    /* ------------------------------ Tir au canon ------------------------------ */

    /** Flamme et fumée à la sortie des canons d'une tourelle (voir Navire3D.tirer). */
    boucheAFeu({ tubes, sens }, force = 1) {
        sons.jouer('canon', { lieu: tubes[0] });
        tubes.forEach((position) => this.#langueDeFeu(position, sens, tubes.length > 1 ? force * 0.8 : force));
    }

    #langueDeFeu(position, sens, force) {
        const cote = vec(0, 1, 0).cross(sens).normalize();
        const haut = sens.clone().cross(cote);
        for (let i = 0; i < 6; i++) { // la langue de feu
            this.fumees.emettre(position.clone().addScaledVector(sens, i * 0.05 * force), sens.clone().multiplyScalar(alea(1.4, 2.6) * force).add(hasard(0.25)), {
                vie: alea(0.22, 0.4), taille: [(0.15 - i * 0.014) * force, 0.03], ...TEINTES.feu, chaleur: 1, refroidit: 1, frein: 5, trous: 0.6,
            });
        }
        for (let i = 0; i < 11; i++) { // l'anneau de fumée qui s'écarte
            const a = (i / 11) * Math.PI * 2;
            const v = cote.clone().multiplyScalar(Math.cos(a)).addScaledVector(haut, Math.sin(a)).multiplyScalar(0.62 * force).addScaledVector(sens, 0.85);
            this.fumees.emettre(position, v, { vie: alea(0.8, 1.3), taille: [alea(0.1, 0.14) * force, 0.05], ...TEINTES.poudre, frein: 2.4, trous: 0.45 });
        }
        for (let i = 0; i < 5; i++) {
            this.fumees.emettre(position, sens.clone().multiplyScalar(alea(0.4, 1.7)).add(hasard(0.2)), {
                vie: alea(1, 1.7), taille: [alea(0.12, 0.2) * force, 0.09], ...TEINTES.poudre, frein: 2, trous: 0.4,
            });
        }
        this.effets.eclair.position.copy(position).addScaledVector(sens, 0.3);
        this.effets.jouer(0.22, (p) => (this.effets.eclair.intensity = 22 * force * (1 - p) ** 2));
        this.secousse = Math.max(this.secousse, 0.12 * force);
    }

    /**
     * Un gros obus en cloche, qui tourne sur lui-même et laisse un chapelet de fumée.
     * `suivi(position, sens, p)` est appelé à chaque image : la caméra cinéma s'en sert.
     */
    async tirerObus(depart, arrivee, duree, { hauteur = 1.5 + depart.distanceTo(arrivee) * 0.16, suivi = null, viseur = 1.5 } = {}) {
        const obus = this.obus.clone();
        this.scene.add(obus);
        const lieu = (p) => vec().lerpVectors(depart, arrivee, p).setY(lerp(depart.y, arrivee.y, p) + Math.sin(p * Math.PI) * hauteur);
        if (viseur) this.#viseur(arrivee, duree, viseur);
        let prochaine = 0;
        await this.effets.jouer(duree, (p) => {
            obus.position.copy(lieu(p));
            obus.lookAt(lieu(p + 0.02));
            obus.children[0].rotation.z = p * 16;
            const sens = lieu(p + 0.01).sub(obus.position).normalize();
            for (; prochaine < p; prochaine += 0.035) {
                this.fumees.emettre(lieu(prochaine).addScaledVector(sens, -0.22), hasard(0.06), {
                    vie: alea(0.5, 0.8), taille: [alea(0.07, 0.1), 0.03], ...TEINTES.poudre, trous: 0.35,
                });
            }
            suivi?.(obus.position, sens, p);
        });
        this.scene.remove(obus);
    }

    /** Un cercle se resserre sur l'eau, là où l'obus va tomber. `rayon` : au départ, en cases. */
    async #viseur(position, duree, rayon) {
        const matiere = new THREE.MeshBasicMaterial({ color: '#ffffff', transparent: true, depthWrite: false, toneMapped: false });
        const cercle = new THREE.Mesh(FORME_VISEUR, matiere);
        this.scene.add(cercle);
        await this.effets.jouer(duree, (p) => {
            cercle.position.set(position.x, this.eau(position.x, position.z) + 0.07, position.z);
            cercle.rotation.y = p * 2.5;
            cercle.scale.setScalar(lerp(rayon, 0.4, p * p));
            matiere.opacity = smoothstep(p, 0, 0.3) * 0.85;
        });
        this.scene.remove(cercle);
        matiere.dispose();
    }

    /* ------------------------------ Impacts ------------------------------ */

    /** Raté : couronne d'eau, colonne et gouttes qui retombent. */
    gerbe(position, force = 1) {
        sons.jouer('plouf', { force, lieu: position });
        this.#couronne(position, force);
        for (let i = 0; i < 13; i++) { // la colonne : de grosses boules d'eau, les plus petites en haut
            const h = i / 13;
            this.fumees.emettre(position.clone().add(vec(alea(-0.06, 0.06), 0, alea(-0.06, 0.06))), vec(alea(-0.12, 0.12), lerp(1.4, 4.3, h) * force ** 0.5, alea(-0.12, 0.12)), {
                vie: lerp(0.75, 1.35, h), taille: [lerp(0.27, 0.12, h) * force, 0.05], ...TEINTES.eau, gravite: 5.6, trous: 0.8, relief: 0.3, gonfle: 0.12,
            });
        }
        this.eclabousser(position, 46 * force, 1.25, [2, 4.6]);
        this.effets.onde(position, 0xffffff, 1.05 * force, 1.4);
        this.effets.onde(position, 0xffffff, 0.6 * force, 0.8);
        this.secousse = Math.max(this.secousse, 0.05 * force);
    }

    /** Gouttes qui sautent et retombent. */
    eclabousser(position, nombre, ecart, [bas, haut], teintes = TEINTES.eau) {
        for (let i = 0; i < nombre; i++) {
            const a = alea(0, 6.28), v = alea(0.25, 1) * ecart;
            this.gouttes.emettre(position, vec(Math.cos(a) * v, alea(bas, haut), Math.sin(a) * v), {
                vie: 2.2, taille: [alea(0.025, 0.065), 0.02], ...teintes, gravite: 7, etire: 0.16, relief: 0, gonfle: 0.04, trous: 1,
            });
        }
    }

    async #couronne(position, force) {
        const matiere = MATIERE_COURONNE.clone();
        matiere.uniforms.graine.value = alea(0, 9);
        const couronne = new THREE.Mesh(FORME_COURONNE, matiere);
        couronne.position.copy(position);
        couronne.scale.setScalar(force);
        couronne.frustumCulled = false;
        this.scene.add(couronne);
        await this.effets.jouer(0.95, (p) => {
            matiere.uniforms.p.value = p;
            couronne.position.y = this.eau(position.x, position.z) - 0.04;
        });
        this.scene.remove(couronne);
        matiere.dispose();
    }

    /** Touché (force 1) ou coulé (force 2) : boule de feu bosselée, éclats, étincelles, onde de choc. */
    explosion(position, force = 1) {
        sons.jouer(force >= 2 ? 'coule' : 'explosion', { force: Math.min(1, force), lieu: position });
        const f = force ** 0.45;
        const centre = position.clone().setY(position.y + 0.28);
        // Un éclair blanc de deux images, puis la boule de feu
        this.fumees.emettre(centre, vec(), { vie: 0.13, taille: [0.62 * f, 0.7 * f], ...TEINTES.or, chaleur: 1, refroidit: 4, relief: 0.15, gonfle: 0.3, trous: 0.7 });
        for (let i = 0; i < 15 * f; i++) {
            const sens = hasard(1).normalize();
            sens.y = Math.abs(sens.y) * 1.25;
            this.fumees.emettre(centre.clone().addScaledVector(sens, 0.12 * f), sens.multiplyScalar(alea(0.9, 2.3) * f), {
                vie: alea(0.9, 1.7), taille: [alea(0.2, 0.36) * f, 0.16], ...TEINTES.feu, chaleur: 1, refroidit: alea(0.3, 0.5), frein: 3.4, attente: alea(0, 0.09), trous: 0.42,
            });
        }
        for (let i = 0; i < 8 * f; i++) { // le champignon qui monte ensuite
            this.fumees.emettre(centre.clone().add(hasard(0.15)), vec(alea(-0.2, 0.35), alea(0.8, 1.7), alea(-0.25, 0.25)), {
                vie: alea(1.7, 2.8), taille: [alea(0.2, 0.32) * f, 0.4 * f], ...TEINTES.fumee, chaleur: 0.8, refroidit: 0.2, frein: 0.9, attente: alea(0.08, 0.3), trous: 0.3,
            });
        }
        for (let i = 0; i < 30 * f; i++) {
            this.effets.feux.emettre(centre, hasard(3.4).setY(alea(1.5, 5.4)), {
                vie: alea(0.5, 1.2), taille: [0.09, 0.03], couleur: [[1, 0.88, 0.5], [1, 0.25, 0.2]], gravite: 6.5,
            });
        }
        this.debris.lancer(centre, Math.round(11 * force));
        this.eclabousser(position, 20 * f, 1.7, [1.2, 3.2]);
        this.effets.onde(position, 0xffd9a0, 1.3 * f, 0.6);
        this.effets.onde(position, 0xffffff, 1.7 * f, 1.1);
        this.effets.eclair.position.copy(centre).setY(1.1);
        this.effets.jouer(0.5, (p) => (this.effets.eclair.intensity = 65 * force * (1 - p) ** 2));
        this.secousse = Math.max(this.secousse, 0.26 * f);
    }

    /** Caisse ramassée : pièces d'or qui sautent. */
    butin(position) {
        sons.jouer('caisse');
        this.debris.lancer(position.clone().setY(position.y + 0.35), 16, 'piece');
        this.eclabousser(position, 18, 1, [1.4, 3]);
        for (let i = 0; i < 9; i++) {
            this.fumees.emettre(position.clone().setY(position.y + 0.3), hasard(1).setY(alea(0.5, 1.4)), { vie: alea(0.5, 0.9), taille: [alea(0.09, 0.16), 0.04], ...TEINTES.or, frein: 2.5 });
        }
        this.effets.onde(position, 0xffe9a8, 1.1, 0.9);
    }

    /** Petites bulles et bouillonnement au-dessus d'un navire qui coule. */
    bouillons(position, etendue, delta) {
        // `debit` par seconde, quel que soit le nombre d'images par seconde
        const debit = 28 * (etendue.x + etendue.z) * delta;
        for (let i = 0; i < Math.floor(debit + Math.random()); i++) {
            const lieu = position.clone().add(vec(alea(-1, 1) * etendue.x, 0, alea(-1, 1) * etendue.z));
            lieu.y = this.eau(lieu.x, lieu.z);
            this.fumees.emettre(lieu, vec(0, alea(0.02, 0.14), 0), { vie: alea(0.35, 0.8), taille: [alea(0.04, 0.12), 0.02], ...TEINTES.ecume, relief: 0.12, trous: 0.75 });
        }
    }

    /* ------------------------------ Armes spéciales ------------------------------ */

    /**
     * Joue l'arrivée d'une arme spéciale ; les explosions suivent, case par case.
     * @param {string} nom         nom de l'arme (table armes)
     * @param {THREE.Vector3[]} cibles  les cases visées
     * @param {object} o  bouches : canons du navire qui tire (vide si c'est l'ennemi) ; loin : d'où arrivent
     *   les tirs sinon ; bord : début de la ligne (torpille) ; colonne : [haut, bas] de la colonne (fusée)
     */
    async arme(nom, cibles, { bouches = [], loin, bord, colonne }) {
        const centre = cibles.reduce((s, c) => s.add(c), vec()).divideScalar(cibles.length);
        if (nom === 'Raid aérien') return this.#raid(cibles);
        if (nom === 'Torpille') return this.#lancerTorpille(bord, cibles[0]);
        if (nom === 'Sonar') return Promise.all([this.#canonner(cibles, bouches, loin, 1.05), this.#sonar(centre)]);
        if (nom === 'Fusée éclairante') return Promise.all([this.#fusee(centre, colonne), this.#canonner(cibles, bouches, loin, 1.3)]);
        if (nom === 'Salve en croix') return this.#grappe(cibles, centre, bouches, loin);
        if (nom === 'Tir double') return this.#canonner([cibles[0], cibles[0]], bouches, loin, 1.05, 0.22);
        return this.#canonner(cibles, bouches, loin, 1.1, 0.09); // Bordée, et toute arme à venir
    }

    /** Un obus par case, des canons du navire (ou de l'horizon), à intervalles réguliers. */
    #canonner(cibles, bouches, loin, duree, ecart = 0) {
        return Promise.all(cibles.map(async (cible, i) => {
            const bouche = bouches[i % Math.max(1, bouches.length)];
            if (ecart) await this.effets.jouer(i * ecart + 0.01, () => {});
            if (bouche) this.boucheAFeu(bouche);
            else sons.jouer('canon-loin');
            await this.tirerObus(bouche?.position ?? loin.clone().add(vec(0, 0, i * 0.5)), cible, duree, { viseur: cibles.length > 2 ? 0.6 : 1.5 });
        }));
    }

    /** Trois avions en formation : chacun lâche sa bombe au-dessus de sa case. */
    async #raid(cibles) {
        const avions = await Promise.all(cibles.map(async () => {
            const groupe = new THREE.Group();
            const modele = await poserModele(groupe, 'avion');
            groupe.scale.setScalar(1.75);
            groupe.helice = modele.getObjectByName('Helice_1');
            this.scene.add(groupe);
            return groupe;
        }));
        const bombes = cibles.map(() => this.obus.clone());
        sons.jouer('avion');
        const DUREE = 2.7, LACHER = 0.46, CHUTE = 0.2; // les deux derniers : en part de la durée
        let trainee = 0;
        const passage = this.effets.jouer(DUREE, (p) => {
            const fumer = p > trainee;
            if (fumer) trainee = p + 0.012;
            cibles.forEach((cible, i) => {
                const recul = Math.abs(i - (cibles.length - 1) / 2) * 0.9; // formation en V
                const z = cible.z + lerp(13, -15, p) + recul + 0.6;
                const y = 2 + ((p - 0.5) * 3.2) ** 2 + Math.sin(p * 20 + i) * 0.03;
                const avion = avions[i];
                avion.position.set(cible.x, y, z);
                avion.rotation.set(0, Math.PI / 2, 0); // le modèle regarde vers +X : on le tourne vers -Z
                avion.children[0].rotation.set(Math.sin(p * 9 + i) * 0.12, 0, (p - 0.5) * 0.9);
                if (avion.helice) avion.helice.rotation.x = p * 190;
                const q = (p - LACHER) / CHUTE;
                const bombe = bombes[i];
                if (q > 0 && q < 1) {
                    if (!bombe.parent) this.scene.add(bombe);
                    const avant = 1.4 * (1 - q);
                    bombe.position.set(cible.x, lerp(2, cible.y, q * q), cible.z + avant);
                    bombe.lookAt(cible.x, cible.y - 0.6 - q * 3, cible.z);
                } else if (q >= 1 && bombe.parent) {
                    this.scene.remove(bombe);
                }
                if (fumer) this.fumees.emettre(avion.position.clone().add(vec(0, 0, 0.5)), hasard(0.05), { vie: 0.9, taille: [0.06, 0.02], ...TEINTES.vapeur });
            });
        });
        passage.then(() => this.scene.remove(...avions, ...bombes));
        return this.effets.jouer(DUREE * (LACHER + CHUTE), () => {}); // les bombes touchent l'eau : place aux explosions
    }

    /** Elle entre au bord de la grille et file au ras de l'eau, avec son sillage. */
    async #lancerTorpille(depart, arrivee) {
        const torpille = this.torpille.clone();
        this.scene.add(torpille);
        const longueur = depart.distanceTo(arrivee);
        this.gerbe(depart, 0.55);
        sons.jouer('torpille', { lieu: depart });
        const duree = 0.5 + longueur * 0.13;
        let ecume = 0;
        await this.effets.jouer(duree, (p) => {
            const lieu = vec().lerpVectors(depart, arrivee, p ** 1.25);
            lieu.y = this.eau(lieu.x, lieu.z) + 0.02 + Math.abs(Math.sin(p * longueur * 1.1)) * 0.07; // elle rebondit sur les vagues
            torpille.position.copy(lieu);
            torpille.rotation.z = Math.cos(p * longueur * 1.1) * 0.12;
            torpille.children[0].rotation.x = p * longueur * 5;
            if (p < ecume) return;
            ecume = p + 0.016 / duree;
            for (const cote of [-1, 1]) {
                this.fumees.emettre(lieu.clone().add(vec(-0.3, -0.03, cote * 0.05)), vec(alea(-0.3, 0), alea(0.05, 0.35), cote * alea(0.2, 0.5)), {
                    vie: alea(0.5, 1.1), taille: [alea(0.05, 0.1), 0.02], ...TEINTES.ecume, frein: 1.5, relief: 0.2, trous: 0.55,
                });
            }
        });
        this.scene.remove(torpille);
    }

    /** Trois dômes d'ondes qui balaient la zone 3 × 3. */
    #sonar(centre) {
        sons.jouer('sonar');
        return Promise.all([0, 1, 2].map(async (i) => {
            await this.effets.jouer(0.35 + i * 0.32, () => {});
            const matiere = MATIERE_DOME.clone();
            const dome = new THREE.Mesh(FORME_DOME, matiere);
            dome.position.copy(centre);
            dome.renderOrder = 5;
            this.scene.add(dome);
            this.effets.onde(centre, 0xf3efe6, 2.1, 1.1);
            await this.effets.jouer(1.1, (p) => {
                dome.scale.setScalar(0.05 + 2.1 * (1 - (1 - p) ** 2));
                matiere.uniforms.force.value = (1 - p) ** 1.2;
            });
            this.scene.remove(dome);
            matiere.dispose();
        }));
    }

    /** Une étoile monte, éclate, et éclaire toute la colonne. */
    async #fusee(centre, [haut, bas]) {
        const etoile = new THREE.Vector3();
        sons.jouer('fusee');
        const longueur = haut.distanceTo(bas) + 1;
        const matiere = new THREE.MeshBasicMaterial({ color: '#fff0c2', transparent: true, opacity: 0, depthWrite: false, blending: THREE.AdditiveBlending });
        const nappe = new THREE.Mesh(new THREE.PlaneGeometry(1, longueur).rotateX(-Math.PI / 2), matiere);
        nappe.position.lerpVectors(haut, bas, 0.5).setY(0.22);
        this.scene.add(nappe);
        const { eclair } = this.effets;
        let eclatee = false, eclat = 0;
        await this.effets.jouer(2.1, (p) => {
            const montee = Math.min(1, p / 0.3);
            if (p < 0.3) etoile.set(lerp(centre.x - 3, centre.x, montee), 0.2 + 3.1 * (1 - (1 - montee) ** 2), lerp(haut.z, (haut.z + bas.z) / 2, montee));
            else etoile.y = 3.3 - (p - 0.3) * 1.2;
            if (p >= 0.3 && !eclatee) {
                eclatee = true;
                for (let i = 0; i < 26; i++) this.gouttes.emettre(etoile, hasard(1).normalize().multiplyScalar(alea(1.5, 3.2)), { vie: alea(0.6, 1.1), taille: [0.06, 0.02], ...TEINTES.or, chaleur: 1, refroidit: 1, frein: 2.5, relief: 0 });
            }
            const force = p < 0.3 ? 0.15 * montee : (1 - (p - 0.3) / 0.7) ** 0.7;
            matiere.opacity = 0.3 * force;
            eclair.position.copy(etoile);
            eclair.intensity = 40 * force;
            if (p < eclat) return;
            eclat = p + 0.008;
            this.fumees.emettre(etoile, hasard(0.25), { vie: alea(0.25, 0.5), taille: [p < 0.3 ? 0.09 : 0.17, 0.03], ...TEINTES.or, chaleur: 1, refroidit: 2, trous: 0.5 });
        });
        this.scene.remove(nappe);
        nappe.geometry.dispose();
        matiere.dispose();
    }

    /** Un gros obus monte et s'ouvre en vol : cinq petits retombent en croix. */
    async #grappe(cibles, centre, bouches, loin) {
        const bouche = bouches[0];
        const depart = bouche?.position ?? loin;
        const sommet = centre.clone().lerp(depart, 0.18).setY(3.4);
        if (bouche) this.boucheAFeu(bouche, 1.35);
        await this.tirerObus(depart, sommet, 0.75, { hauteur: 0.7, viseur: 0 });
        for (let i = 0; i < 9; i++) this.fumees.emettre(sommet, hasard(1.5), { vie: alea(0.5, 0.9), taille: [alea(0.13, 0.22), 0.06], ...TEINTES.feu, chaleur: 1, frein: 3 });
        this.secousse = 0.1;
        await Promise.all(cibles.map((cible) => this.tirerObus(sommet, cible, 0.62, { hauteur: 0.25, viseur: 0.6 })));
    }
}

/* ---------------------------------------------------------------- Débris */

/** Planches, tôles, boulons et pièces d'or : ils volent, tournent, retombent, flottent un peu et coulent. */
class Debris {
    constructor(scene, effets) {
        this.effets = effets;
        const formes = {
            planche: [new THREE.BoxGeometry(0.2, 0.025, 0.055), '#d9a45f'],
            tole: [new THREE.CylinderGeometry(0.1, 0.1, 0.12, 8, 1, false, 0, 2).scale(1, 1, 0.5), '#a9d3df'],
            boulon: [new THREE.TorusGeometry(0.035, 0.016, 6, 8), '#1f4a63'],
            piece: [new THREE.CylinderGeometry(0.075, 0.075, 0.022, 16), '#f4c44e'],
        };
        this.genres = {};
        for (const [nom, [forme, couleur]] of Object.entries(formes)) {
            const maille = new THREE.InstancedMesh(forme, new THREE.MeshStandardMaterial({ color: couleur, roughness: 0.55, emissive: nom === 'piece' ? '#a86a10' : '#000000', side: THREE.DoubleSide }), 60);
            maille.count = 0;
            maille.castShadow = true;
            maille.frustumCulled = false;
            scene.add(maille);
            this.genres[nom] = { maille, vivants: [] };
        }
    }

    lancer(position, nombre, genre = null) {
        for (let i = 0; i < nombre; i++) {
            const { vivants } = this.genres[genre ?? ['planche', 'planche', 'tole', 'boulon'][i % 4]];
            if (vivants.length >= 60) vivants.shift();
            const a = alea(0, 6.28), v = alea(0.5, 2.1);
            vivants.push({
                position: position.clone(), vitesse: vec(Math.cos(a) * v, alea(2.2, 5), Math.sin(a) * v), taille: alea(0.75, 1.35),
                tour: new THREE.Euler(alea(0, 6), alea(0, 6), 0), rotation: hasard(11), eau: 0,
            });
        }
    }

    animer(delta, eau) {
        for (const { maille, vivants } of Object.values(this.genres)) {
            for (let i = vivants.length - 1; i >= 0; i--) {
                const d = vivants[i];
                const niveau = eau(d.position.x, d.position.z);
                if (!d.eau) {
                    d.vitesse.y -= 7.5 * delta;
                    d.position.addScaledVector(d.vitesse, delta);
                    d.tour.x += d.rotation.x * delta;
                    d.tour.y += d.rotation.y * delta;
                    if (d.vitesse.y < 0 && d.position.y < niveau) {
                        d.eau = 0.001;
                        for (let k = 0; k < 4; k++) this.effets.gouttes.emettre(d.position, vec(alea(-0.5, 0.5), alea(0.8, 1.7), alea(-0.5, 0.5)), { vie: 1, taille: [0.03, 0.015], ...TEINTES.eau, gravite: 6, etire: 0.15, relief: 0 });
                    }
                } else {
                    d.eau += delta;
                    d.position.y = niveau + 0.02 - Math.max(0, d.eau - 1.6) * 0.12;
                    d.tour.x *= 1 - Math.min(1, delta * 6);
                    if (d.eau > 2.8) vivants.splice(i, 1);
                }
            }
            maille.count = vivants.length;
            vivants.forEach((d, i) => maille.setMatrixAt(i, MATRICE.compose(d.position, TOUR.setFromEuler(d.tour), ECHELLE.setScalar(d.taille))));
            maille.instanceMatrix.needsUpdate = true;
        }
    }
}

/* ---------------------------------------------------------------- Flammes */

/** Les incendies : trois langues de feu par foyer, qui dansent dans le vertex shader. */
class Flammes {
    constructor(scene, nombre = 60) {
        this.nombre = nombre;
        const profil = [[0, 0], [0.55, 0.06], [0.95, 0.24], [1, 0.42], [0.78, 0.7], [0.42, 1.02], [0.14, 1.3], [0, 1.45]];
        const forme = new THREE.LatheGeometry(profil.map(([r, y]) => new THREE.Vector2(r, y)), 12);
        this.graines = new THREE.InstancedBufferAttribute(new Float32Array(nombre * 3), 1);
        forme.setAttribute('graine', this.graines);
        this.maille = new THREE.InstancedMesh(forme, new THREE.ShaderMaterial({
            uniforms: { temps: { value: 0 } },
            vertexShader: /* glsl */ `
                attribute float graine;
                uniform float temps;
                varying float vHaut, vFace;
                void main() {
                    vec3 p = position;
                    float t = temps * 6.0 + graine * 7.0;
                    p.xz *= 1.0 + 0.14 * sin(t * 1.7 + p.y * 6.0);
                    p.x += sin(t + p.y * 3.6) * 0.42 * p.y * p.y;
                    p.z += cos(t * 0.8 + p.y * 3.0) * 0.32 * p.y * p.y;
                    p.y *= 0.92 + 0.2 * sin(t * 1.3);
                    vHaut = position.y / 1.45;
                    vec4 vue = viewMatrix * modelMatrix * instanceMatrix * vec4(p, 1.0);
                    vFace = max(0.0, dot(normalize(mat3(viewMatrix) * mat3(modelMatrix) * mat3(instanceMatrix) * normal), normalize(-vue.xyz)));
                    gl_Position = projectionMatrix * vue;
                }`,
            // Trois tons francs : rose au bord, orange, jaune au cœur
            fragmentShader: /* glsl */ `
                varying float vHaut, vFace;
                void main() {
                    float coeur = vFace * 1.15 - vHaut * 0.62;
                    vec3 c = mix(vec3(0.92, 0.10, 0.26), vec3(1.0, 0.42, 0.07), smoothstep(0.22, 0.28, coeur));
                    c = mix(c, vec3(1.0, 0.83, 0.30), smoothstep(0.55, 0.61, coeur));
                    gl_FragColor = vec4(c, 1.0);
                    #include <colorspace_fragment>
                }`,
        }), nombre * 3);
        this.maille.count = 0;
        this.maille.frustumCulled = false;
        scene.add(this.maille);
    }

    animer(temps, foyers) {
        this.maille.material.uniforms.temps.value = temps;
        const n = Math.min(this.nombre, foyers.length);
        for (let i = 0; i < n; i++) {
            const { position, force, hauteur = 0 } = foyers[i];
            for (let k = 0; k < 3; k++) {
                const a = k * 2.1 + i;
                const t = (k ? 0.1 : 0.155) * Math.min(1.3, 0.45 + force * 0.55);
                ECHELLE.set(t, t * 1.75, t);
                TOUR.identity();
                POINT.set(position.x + Math.cos(a) * (k ? 0.15 : 0), position.y + hauteur - 0.06, position.z + Math.sin(a) * (k ? 0.15 : 0));
                this.maille.setMatrixAt(i * 3 + k, MATRICE.compose(POINT, TOUR, ECHELLE));
                this.graines.array[i * 3 + k] = i * 1.7 + k * 0.9;
            }
        }
        this.maille.count = n * 3;
        this.maille.instanceMatrix.needsUpdate = this.graines.needsUpdate = true;
    }
}

/* ---------------------------------------------------------------- Formes partagées */

const [MATRICE, TOUR, ECHELLE, POINT] = [new THREE.Matrix4(), new THREE.Quaternion(), new THREE.Vector3(), new THREE.Vector3()];
const FORME_DOME = new THREE.SphereGeometry(1, 40, 20, 0, Math.PI * 2, 0, Math.PI / 2);
// Viseur : quatre arcs de cercle
const FORME_VISEUR = mergeGeometries([0, 1, 2, 3].map((i) => new THREE.RingGeometry(0.86, 1, 12, 1, i * (Math.PI / 2), 1.05))).rotateX(-Math.PI / 2);
const FORME_COURONNE = new THREE.CylinderGeometry(1, 1, 1, 72, 10, true).translate(0, 0.5, 0);

const MATIERE_COURONNE = new THREE.ShaderMaterial({
    uniforms: { p: { value: 0 }, graine: { value: 0 } },
    side: THREE.DoubleSide,
    vertexShader: /* glsl */ `
        uniform float p, graine;
        varying float vH, vA, vPic;
        void main() {
            float a = atan(position.z, position.x), h = position.y;
            float pic = 0.55 + 0.45 * abs(sin(a * 4.5 + graine)) * (0.75 + 0.25 * sin(a * 3.0 + graine * 2.0)); // dents de la couronne
            float monte = sin(3.1416 * pow(min(1.0, p * 1.04), 0.7));
            float r = 0.17 + 0.34 * sqrt(p) + h * h * (0.12 + 0.34 * p);
            vec3 q = vec3(cos(a) * r, h * pic * monte * 0.88, sin(a) * r);
            vH = h; vA = a; vPic = pic;
            gl_Position = projectionMatrix * modelViewMatrix * vec4(q, 1.0);
        }`,
    fragmentShader: /* glsl */ `
        uniform float p, graine;
        varying float vH, vA, vPic;
        void main() {
            float trou = 0.5 + 0.5 * sin(vA * 13.0 + graine) * sin(vH * 9.0 - p * 6.0);
            if (trou < (p - 0.45) * 1.9 * (0.4 + vH)) discard; // elle se déchire en retombant
            float ton = smoothstep(0.0, 0.08, vH - 0.62 + 0.12 * sin(vA * 9.0 + graine));
            vec3 c = mix(vec3(0.20, 0.56, 0.68), vec3(0.62, 0.86, 0.91), smoothstep(0.1, 0.18, vH + 0.06 * sin(vA * 7.0)));
            gl_FragColor = vec4(mix(c, vec3(1.0), ton), 1.0);
            #include <colorspace_fragment>
        }`,
});

const MATIERE_DOME = new THREE.ShaderMaterial({
    uniforms: { force: { value: 1 } },
    transparent: true,
    depthWrite: false,
    side: THREE.DoubleSide,
    vertexShader: /* glsl */ `
        varying float vBord, vH;
        void main() {
            vec4 vue = modelViewMatrix * vec4(position, 1.0);
            vBord = 1.0 - abs(dot(normalize(normalMatrix * normal), normalize(-vue.xyz)));
            vH = position.y;
            gl_Position = projectionMatrix * vue;
        }`,
    fragmentShader: /* glsl */ `
        uniform float force;
        varying float vBord, vH;
        void main() {
            float lignes = smoothstep(0.75, 0.95, abs(sin(vH * 19.0)));
            gl_FragColor = vec4(mix(vec3(0.66, 0.90, 0.95), vec3(1.0), lignes), force * (pow(vBord, 2.2) * 0.75 + lignes * 0.22 + 0.05));
            #include <colorspace_fragment>
        }`,
});

/** Une pièce tournée autour de l'axe Z, d'une seule couleur (écrite dans les sommets). */
function tournee(profil, couleur, cotes = 20) {
    const forme = new THREE.LatheGeometry(profil.map(([r, z]) => new THREE.Vector2(r, z)), cotes).rotateX(Math.PI / 2);
    const c = new THREE.Color(couleur);
    const n = forme.attributes.position.count;
    forme.setAttribute('color', new THREE.Float32BufferAttribute(Array.from({ length: n }, () => c.toArray()).flat(), 3));
    return forme;
}

const peinture = () => new THREE.MeshStandardMaterial({ vertexColors: true, roughness: 0.35, side: THREE.DoubleSide });

/** Le gros obus du jeu, nez vers +Z. Un groupe : `lookAt` oriente le groupe, la maille tourne dedans. */
function creerObus() {
    const forme = mergeGeometries([
        tournee([[0, -0.2], [0.085, -0.2], [0.095, -0.17], [0.095, -0.02]], '#1f4a63'),
        tournee([[0.098, -0.02], [0.1, 0], [0.1, 0.05], [0.096, 0.07]], '#e0357f'),
        tournee([[0.095, 0.07], [0.085, 0.13], [0.06, 0.2], [0.025, 0.25], [0, 0.262]], '#f6efdf'),
        ...[0, 1, 2].map((i) => { // ailerons
            const aileron = new THREE.BoxGeometry(0.012, 0.1, 0.1).translate(0, 0.11, -0.17).rotateZ((i * Math.PI * 2) / 3).toNonIndexed();
            const c = new THREE.Color('#e0357f');
            aileron.setAttribute('color', new THREE.Float32BufferAttribute(Array.from({ length: aileron.attributes.position.count }, () => c.toArray()).flat(), 3));
            aileron.setIndex([...Array(aileron.attributes.position.count).keys()]);
            return aileron;
        }),
    ]);
    const maille = new THREE.Mesh(forme, peinture());
    maille.castShadow = true;
    return new THREE.Group().add(maille);
}

/** Torpille, nez vers +X. */
function creerTorpille() {
    const forme = mergeGeometries([
        tournee([[0, -0.42], [0.05, -0.4], [0.105, -0.26], [0.115, -0.12], [0.115, 0.14]], '#f6efdf'),
        tournee([[0.118, 0.14], [0.118, 0.2]], '#1f4a63'),
        tournee([[0.115, 0.2], [0.1, 0.3], [0.06, 0.375], [0, 0.4]], '#e0357f'),
    ]).rotateY(Math.PI / 2);
    const maille = new THREE.Mesh(forme, peinture());
    const helice = new THREE.Mesh(new THREE.BoxGeometry(0.03, 0.24, 0.06), new THREE.MeshStandardMaterial({ color: '#f4c44e' }));
    helice.position.x = -0.44;
    const corps = new THREE.Group().add(maille, helice);
    return new THREE.Group().add(corps);
}
