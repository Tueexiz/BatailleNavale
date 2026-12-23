/**
 * Les cinématiques d'ouverture, jouées dans la vraie scène du jeu : même mer, mêmes navires, même ciel.
 *   cale         : un navire quitte le chantier naval et plonge (« Mise à l'eau »)
 *   combat       : ma flotte pointe ses canons et tire une salve (« Au combat »)
 * À la fin, la caméra s'envole jusqu'à la grille, sans coupure.
 *
 * Tout dépend d'une seule horloge, `t`. Tant que `jouer` n'est pas appelé, elle reste à 0 : la première
 * image est fixe et ressemble à l'affiche qu'on voit pendant le chargement (public/images/affiches).
 */
import * as THREE from 'three';
import { hauteurEau } from '../Mer';
import { Navire3D, poserModele } from '../Flotte3D';
import { Lettres } from '../Lettres';
import { TEINTES } from './Bouffees';
import { Embruns } from './Embruns';
import { sons } from './Sons';

const POLICE = 'https://fonts.bunny.net/archivo-black/files/archivo-black-latin-400-normal.woff';
const alea = (min, max) => min + Math.random() * (max - min);
const vec = (x = 0, y = 0, z = 0) => new THREE.Vector3(x, y, z);
const { lerp, smoothstep, smootherstep } = THREE.MathUtils;
const surgir = (p) => 1 - 2 ** (-10 * Math.min(1, Math.max(0, p))); // vite au début, très doux à la fin

const PENTE = Math.atan(0.14); // la rampe du modèle (scripts/blender/flotte.py, cale)
const IMPACT = 2.05; // l'étrave touche l'eau

// Caméra : { t, oeil, cible }, en cases autour du centre de la scène. Entre deux plans, elle glisse sans à-coup.
const FILMS = {
    cale: {
        mots: ['MISE À', "L'EAU"],
        lettres: { z: 0.7, largeur: 9.4, hauteurMax: 3.5 },
        surgit: 2.95,
        vol: [4.7, 1.7],
        centre: (taille) => -taille / 2 - 5.5,
        plans: [
            { t: 0, oeil: [0.75, 0.34, 2.5], cible: [-0.02, 1.02, -3.2] },
            { t: 1.2, oeil: [0.62, 0.3, 1.9], cible: [0, 0.95, -3] },
            { t: 2, oeil: [0.95, 0.4, 3.9], cible: [0, 0.62, -0.6] },
            { t: 2.5, oeil: [0.7, 0.5, 5.6], cible: [0, 0.7, 0] },
            { t: 3.2, oeil: [-0.5, 1.0, 11.2], cible: [0.2, 1.15, 0.5] },
            { t: 5, oeil: [-0.2, 1.5, 12.8], cible: [0.1, 1.25, 0.5] },
        ],
    },
    combat: {
        mots: ['AU', 'COMBAT'],
        lettres: { z: -7.6, largeur: 9.6, hauteurMax: 4.2 },
        surgit: 0.35,
        vol: [2.5, 1.4],
        centre: (taille) => taille / 2 - 5,
        plans: [
            { t: 0, oeil: [-2.6, 0.55, 7.2], cible: [0.2, 0.9, -5] },
            { t: 1.3, oeil: [-1.4, 2.3, 8], cible: [0.1, 0.7, -6] },
            { t: 2.9, oeil: [0, 3.1, 8.8], cible: [0, 0.8, -7] },
        ],
    },
};

// Le chemin du navire lancé : tout droit sur la rampe, puis il tourne et sort par la droite
const ROUTE = new THREE.CatmullRomCurve3([[0, -3.7], [0, -2.4], [0, -1], [0, 1.4], [0.35, 3.6], [1.9, 5.7], [5, 6.9], [10, 7.4], [20, 7.8], [34, 8.2]].map(([x, z]) => vec(x, 0, z)), false, 'centripetal');
const LONGUEUR = ROUTE.getLength();

/** Distance parcourue : le navire s'élance, puis l'eau le freine. */
function parcours(t) {
    const elan = Math.max(0, Math.min(t, IMPACT) - 0.7);
    const apres = Math.max(0, t - IMPACT);
    return 1.35 * elan ** 2 + 2.3 * apres + 1.9 * (1 - Math.exp(-1.9 * apres));
}

export class Cinematique {
    /**
     * @param {Scene3D} jeu
     * @param {{style: string, bateaux?: Object<string, string>}} options  bateaux : mes bateaux de la boutique, par navire
     */
    constructor(jeu, { style, bateaux = {} }) {
        this.jeu = jeu;
        this.style = style;
        this.film = FILMS[style];
        this.bateaux = bateaux;
        this.t = 0;
        this.lancee = false;
        this.faits = new Set();
        this.centre = vec(jeu.grilles.alliee.position.x + jeu.taille / 2 - 0.5, 0, this.film.centre(jeu.taille));
        this.groupe = new THREE.Group();
        this.groupe.position.copy(this.centre);
        jeu.scene.add(this.groupe);
        this.acteurs = []; // les navires du film, en plus de ceux du jeu
        this.fini = new Promise((r) => (this.finir = r));

        // Un éclairage d'appoint, de face : sans lui, les lettres et les étraves seraient à contre-jour
        this.appoint = new THREE.DirectionalLight('#fff0dc', 0);
        this.appoint.position.copy(this.centre).add(vec(-9, 7, 11));
        this.appoint.target.position.copy(this.centre);
        jeu.scene.add(this.appoint, this.appoint.target);

        const { z, ...tailles } = this.film.lettres;
        this.lettres = new Lettres({ scene: jeu.scene, renderer: jeu.renderer, uniforms: jeu.mer.uniforms }, {
            ...tailles, x: this.centre.x, z: this.centre.z + z, couleur: jeu.ambiance.lettres,
        });
        this.embruns = new Embruns(jeu.scene, jeu.ambiance);
        jeu.voilerGrilles(0);
        if (style === 'cale') this.#preparerCale();
        this.pret = this.lettres.charger(POLICE)
            .then(() => {
                this.mots = this.lettres.composer(this.film.mots).map((m) => ({ m, y: m.position.y }));
                this.#placerLettres();
            })
            .catch((e) => console.warn('Police des lettres 3D indisponible', e));
        this.#placerCamera();
    }

    #preparerCale() {
        this.chantier = new THREE.Group();
        this.chantier.rotation.y = -Math.PI / 2; // le modèle descend vers +X : ici, vers la caméra
        this.groupe.add(this.chantier);
        poserModele(this.chantier, 'cale').catch((e) => console.error('Modèle 3D introuvable', e));
        this.navire = new Navire3D({ nom: 'Cuirassé', bateau: this.bateaux['Cuirassé'] ?? null, taille: 4, x: 0, y: 0, orientation: 'H' });
        this.groupe.add(this.navire);
        this.acteurs.push(this.navire);
    }

    /** Sous l'affiche : les effets du film sont dessinés une fois, loin de tout, pour que rien ne saccade ensuite. */
    chauffer() {
        this.embruns.jet(vec(0, 0, -400), vec(), { nombre: 8 });
        this.jeu.effets.anime.fumees.emettre(vec(0, 0, -400), vec(), { vie: 0.2, taille: [0.01, 0.01], ...TEINTES.vapeur });
    }

    jouer() {
        this.lancee = true;
        return this.fini;
    }

    /** Le joueur passe le film : la caméra file droit à la grille. */
    passer(vite = false) {
        if (this.terminee || (this.vol && !vite)) return;
        this.jeu.ralentir(1);
        this.lancee = true;
        if (vite) this.vol = { debut: this.t - 1, duree: 1 };
        else this.#envol(0.8);
    }

    #envol(duree) {
        this.vol = { debut: this.t, duree };
        this.arrivee = null;
    }

    /** Fait `action` une seule fois, quand le film arrive à l'instant t. */
    #a(t, nom, action) {
        if (this.t < t || this.vol || this.faits.has(nom)) return;
        this.faits.add(nom);
        action();
    }

    /** @param {number} temps  l'heure de la mer */
    animer(temps, delta) {
        if (this.lancee) this.t += delta;
        this.temps = temps;
        if (this.style === 'cale') this.#jouerCale(delta);
        else this.#jouerCombat();
        this.#a(this.film.surgit, 'lettres', () => this.#jaillir());
        if (this.t >= this.film.vol[0] && !this.vol) this.#envol(this.film.vol[1]);
        this.#placerLettres();
        this.#placerCamera();
        this.embruns.redimensionner(this.jeu.effets.echelle);
        this.embruns.animer(temps, delta);
        if (this.lettres.actives.length) this.lettres.animer();
        if (this.vol && !this.terminee && this.t >= this.vol.debut + this.vol.duree) this.#terminer();
        if (this.terminee && this.t > this.finA + 5) this.jeu.fermerCinematique();
    }

    /* ------------------------------ Les deux films ------------------------------ */

    #jouerCale(delta) {
        const { navire, t } = this;
        const s = parcours(t);
        const u = Math.min(1, s / LONGUEUR);
        const lieu = ROUTE.getPointAt(u), sens = ROUTE.getTangentAt(u);
        navire.position.copy(lieu);
        navire.but.position.copy(lieu);
        navire.rotation.y = navire.but.angle = Math.atan2(-sens.z, sens.x);
        navire.porte = s < 1.9; // pas d'écume tant qu'il est au sec
        navire.animer(this.temps, delta);

        // Sur la rampe, puis à flot : l'étrave plonge, se relève, et le navire se balance
        const flotte = smoothstep(lieu.z, -2.4, 0.2);
        const rampe = 0.02 - 0.14 * lieu.z;
        const apres = Math.max(0, t - IMPACT);
        const balance = Math.exp(-1.7 * apres) * Math.sin(5.2 * apres);
        const { corps } = navire;
        corps.position.y = lerp(rampe, corps.position.y, flotte) - 0.16 * balance;
        corps.rotation.z = lerp(-PENTE, corps.rotation.z, flotte) - 0.15 * balance;
        corps.rotation.x = corps.rotation.x * flotte + 0.05 * Math.exp(-apres) * Math.sin(3.1 * apres) * flotte;

        this.#a(0.15, 'cloche', () => sons.jouer('cloche', { force: 0.8 }));
        this.#a(0.7, 'cales', () => { // on fait sauter les cales : poussière sous la quille
            for (let i = 0; i < 16; i++) {
                const cote = i % 2 ? 1 : -1;
                this.embruns.jet(this.#monde(cote * 0.3, alea(0.4, 0.75), -3.7 + alea(-1.7, 1.7)), vec(cote * 0.9, 0.7, 0.5), { nombre: 14, etale: 0.12, eventail: 0.5, ampleur: 0.7 });
            }
        });
        this.#a(IMPACT, 'plongeon', () => {
            for (const c of [1, -1]) { // deux nappes d'eau s'ouvrent de chaque côté de l'étrave
                for (let i = 0; i < 9; i++) {
                    const p = i / 8;
                    this.embruns.jet(this.#surLEau(c * (0.22 + 0.2 * p), 1 - 1.5 * p), vec(c * lerp(1.6, 3.4, Math.random()), lerp(5, 2.6, p), lerp(2.2, 0.4, p)), { nombre: 150, etale: 0.16, eventail: 0.26, ampleur: 1.4 });
                }
            }
            this.embruns.jet(this.#surLEau(0, 1.2), vec(0, 3.4, 2.6), { nombre: 130, etale: 0.2, eventail: 0.4 });
            this.embruns.mousse(this.#surLEau(0, 0.7), { nombre: 90, etale: 1.3, taille: 1, vie: 3.4 });
            this.jeu.effets.anime.secousse = 0.5;
            sons.jouer('coule', { force: 0.5 });
            this.jeu.ralentir(0.42, 0.12); // l'eau reste suspendue un instant
        });
        this.#a(IMPACT + 0.36, 'reprise', () => this.jeu.ralentir(1, 0.5));
        if (t > IMPACT && t < 6) this.#fendre(navire, lerp(1.9, 0.8, smoothstep(apres, 0, 1.6)), delta);
    }

    #jouerCombat() {
        const { navires, effets } = this.jeu;
        const flotte = [...navires.alliee.values()].filter((n) => n.aspect === 'normal');
        this.#a(0.05, 'joue', () => {
            sons.jouer('cloche', { force: 0.9 });
            flotte.forEach((n) => n.viser(this.#monde(26, 3, -6)));
        });
        flotte.forEach((n, i) => this.#a(1.15 + i * 0.13, `feu${i}`, () => {
            if (n.visee) n.tirer(2).forEach((depart) => effets.anime.boucheAFeu(depart, 1.1));
        }));
        this.#a(2.3, 'repos', () => flotte.forEach((n) => n.relacher()));
    }

    /* ------------------------------ L'eau ------------------------------ */

    #monde(x, y, z) {
        return vec(x, y, z).add(this.centre);
    }

    #surLEau(x, z) {
        const lieu = this.#monde(x, 0, z);
        return lieu.setY(hauteurEau(lieu.x, lieu.z, this.temps));
    }

    /** L'étrave ouvre la mer : deux gerbes qui s'écartent, de la mousse le long de la coque, puis le sillage. */
    #fendre(navire, force, delta) {
        if (!navire.demiLongueur) return;
        const avant = vec(Math.cos(navire.rotation.y), 0, -Math.sin(navire.rotation.y));
        const cote = vec(-avant.z, 0, avant.x);
        const milieu = navire.position.clone().add(this.centre);
        const place = (long, large) => {
            const p = milieu.clone().addScaledVector(avant, navire.demiLongueur * long).addScaledVector(cote, navire.demiLargeur * large);
            return p.setY(hauteurEau(p.x, p.z, this.temps) + 0.03);
        };
        this.reste = (this.reste ?? 0) + delta * 60;
        for (; this.reste >= 1; this.reste--) { // même débit quel que soit le nombre d'images par seconde
            for (const c of [1, -1]) {
                const sens = cote.clone().multiplyScalar(c * alea(0.5, 0.95)).addScaledVector(avant, 0.45).setY(alea(0.6, 1.1)).multiplyScalar(force);
                this.embruns.jet(place(alea(0.66, 0.86), c * 0.5), sens, { nombre: Math.round(3 + 4 * force), etale: 0.05, ampleur: 0.32 * force });
                this.embruns.mousse(place(alea(-0.9, 0.6), c * alea(0.85, 1.15)), { etale: 0.05, taille: 0.26, vie: 1.4, derive: cote.clone().multiplyScalar(c * 0.35) });
            }
            this.embruns.mousse(place(-1.02, 0), { nombre: 2, etale: navire.demiLargeur, taille: 0.5, vie: 3 });
        }
    }

    /** Les lettres crèvent la surface : une ligne d'embruns à leur pied. */
    #jaillir() {
        if (!this.mots) return;
        const { z, largeur } = this.film.lettres;
        for (let i = 0; i < 22; i++) {
            const lieu = this.#surLEau(((i + 0.5) / 22 - 0.5) * largeur, z + 0.1);
            setTimeout(() => {
                this.embruns.jet(lieu, vec(alea(-0.5, 0.5), alea(2.2, 4.4), alea(0.2, 0.9)), { nombre: 60, etale: 0.2, eventail: 0.2, ampleur: 1.2 });
                this.embruns.mousse(lieu.clone().add(vec(0, 0, 0.2)), { nombre: 3, etale: 0.25, taille: 0.7, vie: 2.4 });
            }, i * 18);
        }
        sons.jouer('plouf', { force: 1.2 });
    }

    #placerLettres() {
        const sortie = this.vol ? smoothstep(this.t, this.vol.debut, this.vol.debut + Math.min(0.75, this.vol.duree)) ** 2 : 0;
        const fond = -this.film.lettres.hauteurMax - 1;
        this.mots?.forEach(({ m, y }, i) => {
            const p = surgir((this.t - this.film.surgit - i * 0.045) / 1.4);
            m.position.y = lerp(lerp(fond, y, p), fond, sortie);
            m.rotation.z = (i % 2 ? 1 : -1) * 0.07 * (1 - p);
            m.visible = m.position.y > fond + 0.01;
        });
    }

    /* ------------------------------ La caméra ------------------------------ */

    #placerCamera() {
        const { camera } = this.jeu;
        const oeil = glisser(this.film.plans, 'oeil', this.t).add(this.centre);
        const cible = glisser(this.film.plans, 'cible', this.t).add(this.centre);
        // Écran étroit : on recule pour garder le mot entier
        const recul = camera.aspect < 1 ? THREE.MathUtils.clamp(1.12 / camera.aspect, 1, 2.6) : Math.max(1, 1.45 / camera.aspect);
        oeil.sub(cible).multiplyScalar(recul).add(cible);
        oeil.y = Math.max(oeil.y, 0.22 + hauteurEau(oeil.x, oeil.z, this.temps ?? 4)); // jamais sous une vague

        let k = 0;
        if (this.vol) {
            k = smootherstep(this.t, this.vol.debut, this.vol.debut + this.vol.duree);
            this.arrivee ??= this.jeu.cadrage();
            oeil.lerp(this.arrivee.position, k);
            oeil.y += Math.sin(k * Math.PI) * 1.2; // elle monte avant d'avancer
            cible.lerp(this.arrivee.cible, k);
        }
        if (this.terminee) return; // le joueur a repris la main
        this.jeu.filmer(oeil, cible, this.arrivee?.decalage, k);
        this.jeu.voilerGrilles(smoothstep(k, 0.45, 1));
        this.appoint.intensity = (this.jeu.ambiance.lettres ? 1.5 : 2.9) * (1 - k);
    }

    #terminer() {
        this.terminee = true;
        this.finA = this.t;
        this.jeu.reprendreLaMain();
        this.finir();
    }

    /** Le décor est hors champ : on range tout. */
    ranger() {
        this.jeu.scene.remove(this.groupe);
        this.lettres.retirer();
        this.embruns.retirer();
    }
}

/** Position au temps t sur une suite de plans : courbe d'Hermite, donc aucune cassure en passant d'un plan à l'autre. */
function glisser(plans, nom, t) {
    const i = Math.max(0, plans.findLastIndex((p) => p.t <= t));
    if (i >= plans.length - 1) return vec(...plans.at(-1)[nom]);
    const [a, b] = [plans[i], plans[i + 1]];
    const duree = b.t - a.t, p = (t - a.t) / duree;
    const pente = (j) => (j === 0 || j === plans.length - 1 ? vec() : vec(...plans[j + 1][nom]).sub(vec(...plans[j - 1][nom])).divideScalar(plans[j + 1].t - plans[j - 1].t));
    const [p2, p3] = [p * p, p * p * p];
    return vec(...a[nom]).multiplyScalar(2 * p3 - 3 * p2 + 1)
        .addScaledVector(pente(i), (p3 - 2 * p2 + p) * duree)
        .addScaledVector(vec(...b[nom]), 3 * p2 - 2 * p3)
        .addScaledVector(pente(i + 1), (p3 - p2) * duree);
}
