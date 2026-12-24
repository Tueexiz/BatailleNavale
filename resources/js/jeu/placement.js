/**
 * Page "Placement des bateaux & caisses" (maquette 07).
 * Fait le lien entre l'interface Alpine.js (boutons, liste des bateaux)
 * et la scène 3D. C'est un composant Alpine :
 *   x-data="placement({ taille: 10, flotte: [...], url: '/parties/1/placement' })"
 *
 * Deux étapes : 'navires' (sur ma grille), puis 'caisses' (sur la grille ennemie).
 *
 * Deux façons de poser un navire :
 *   - GLISSER : on l'attrape (dans la liste ou sur la grille), on le lâche sur une case ;
 *   - CLIQUER : on le choisit dans la liste, puis on clique une case (pratique au doigt).
 * Cliquer un navire posé le fait tourner. Le lâcher hors de la grille le retire.
 */
import { NB_CAISSES, casesDuNavire, debutDuNavire, pivoter, placementValide } from './reglesPlacement';
import { chargement } from './chargement';
import { chronoPlacement } from './chronoPlacement';
import { iconeNavire } from './modeles';
import { GRAND_ECRAN, placeLibre } from './placeLibre';
import { sons } from './anime/Sons';

const auHasard = (max) => Math.floor(Math.random() * max);
/** Ensemble des cases "x,y" occupées par une liste de navires. */
const casesPrises = (navires) =>
    new Set(navires.flatMap((n) => casesDuNavire(n.x, n.y, n.taille, n.orientation)).map(([x, y]) => `${x},${y}`));

export function placement({ taille = 10, flotte, url, allies = { navires: [], caisses: [], joueurs: [] }, urlAllies = null, partieId = null, chrono = null, urlPartie = null, numero = null }) {
    // La scène 3D est gardée HORS de l'état Alpine : Alpine rendrait réactifs
    // tous les objets Three.js, ce qui est lent et inutile.
    let scene = null;
    let COULEURS = {};
    let derniereCase = null; // dernière case visée (pour redessiner quand on tourne)

    return {
        taille,
        // Mes navires : { id, nom, taille, cle, pose, x, y, orientation }. pose = false : pas encore sur la grille
        navires: flotte.map((n) => ({ ...n, cle: `moi-${n.id}`, pose: false, x: 0, y: 0, orientation: 'H' })),
        caisses: [], // caisses posées : { x, y }
        allies, // ce que mes coéquipiers ont déjà validé : { navires, caisses, joueurs }
        etape: 'navires',
        choisi: flotte[0]?.id ?? null, // navire qui suit la souris et se pose au clic
        glisse: null, // navire attrapé : { id, prise, origine, depart, bouge }
        survole: null, // navire posé sous la souris
        placeOk: true, // la case visée est-elle libre ?
        tactile: window.matchMedia('(pointer: coarse)').matches, // écran tactile : on adapte la consigne
        pret: false, // la scène 3D est chargée
        valide: false,
        envoi: false,
        erreur: null,
        iconeNavire,
        // Chrono de placement (en ligne) : compte à rebours, puis placement automatique par le serveur
        ...chronoPlacement(chrono),
        ...chargement(), // écran de chargement

        get poses() {
            return this.navires.filter((n) => n.pose);
        },
        get flottePrete() {
            return this.poses.length === this.navires.length;
        },
        get caissesPretes() {
            return this.caisses.length === NB_CAISSES;
        },
        get toutPret() {
            return this.flottePrete && this.caissesPretes;
        },

        /* ---------------- Textes : toujours dire quoi faire ---------------- */

        get titre() {
            if (this.toutPret) return 'Prêt au combat';
            return this.etape === 'navires' ? 'Place ta flotte' : `Cache tes ${NB_CAISSES} caisses`;
        },
        get consigne() {
            if (this.etape === 'caisses') {
                if (this.tactile) return this.caissesPretes ? 'Touche une caisse pour la reprendre.' : 'Touche une case de la grille rose.';
                return this.caissesPretes ? 'Clique une caisse pour la reprendre.' : 'Clique une case de la grille rose pour y cacher une caisse.';
            }
            if (this.glisse?.bouge) return !this.placeOk ? 'Pas de place ici.' : this.tactile ? 'Relâche pour poser.' : 'Relâche pour poser. R pour tourner.';
            if (this.tactile) return this.poses.length ? 'Touche un navire posé pour le tourner.' : 'Glisse un navire sur ta grille.';
            if (this.survole) return 'Clique pour le tourner, glisse pour le déplacer.';
            if (this.flottePrete) return 'Clique un navire pour le tourner, glisse-le pour le déplacer.';
            return 'Glisse un navire sur ta grille, ou clique une case.';
        },
        /** Le gros bouton annonce toujours la prochaine action. */
        get texteBouton() {
            if (this.envoi) return 'Envoi…';
            if (this.toutPret) return 'Au combat !';
            if (this.etape === 'navires') {
                const reste = this.navires.length - this.poses.length;
                return reste ? `Encore ${reste} navire${reste > 1 ? 's' : ''}` : 'Cacher les caisses';
            }
            if (!this.flottePrete) return 'Finir la flotte';
            const reste = NB_CAISSES - this.caisses.length;
            return `Encore ${reste} caisse${reste > 1 ? 's' : ''}`;
        },
        get boutonActif() {
            if (this.envoi || this.valide || !this.pret) return false;
            return this.toutPret || (this.etape === 'navires' ? this.flottePrete : !this.flottePrete);
        },
        suivant() {
            if (this.toutPret) return this.valider();
            this.allerA(this.etape === 'navires' ? 'caisses' : 'navires');
        },

        // Appelée automatiquement par Alpine au chargement du composant.
        // import() dynamique : Three.js n'est téléchargé que sur cette page.
        async init() {
            await this.charger((module3D) => {
                COULEURS = module3D.COULEURS;
                const panneauDroit = Boolean(urlAllies); // en ligne : chrono et coéquipiers
                scene = new module3D.Scene3D(this.$refs.scene, taille, {
                    vue: 'alliee',
                    ecart: 6,
                    plongee: true,
                    ambiance: module3D.ambianceDe(numero),
                    // Place prise par les panneaux, en pixels
                    marges: () => (window.innerWidth >= GRAND_ECRAN
                        ? { haut: 112, bas: 76, gauche: 300, droite: panneauDroit ? 300 : 20 }
                        : placeLibre(this.$refs)),
                });
                scene.precharger(flotte);
                scene.onSurvol = (c) => this.survoler(c);
                scene.onClic = (c) => this.cliquer(c);
                scene.onAppui = (c, evenement) => this.attraperSurLaGrille(c, evenement);
                this.dessiner();
                sons.demarrer(module3D.AMBIANCES[module3D.ambianceDe(numero)].sons);
                return scene;
            }, { style: 'mise-a-leau', numero, bateaux: Object.fromEntries(flotte.map((n) => [n.nom, n.bateau])) });
            this.pret = true;

            // Partie en ligne : on écoute les validations des autres joueurs, et le départ de la partie
            // (quand le chrono expire, le serveur place ma flotte au hasard et démarre la partie)
            if (partieId && urlAllies) {
                window.Echo.private(`partie.${partieId}`)
                    .listen('PlacementValide', () => this.rechargerAllies())
                    .listen('PartieDemarree', () => (window.location = urlPartie))
                    .listen('PartieTerminee', (e) => (window.location = e.url));
            }
            this.demarrerChronoPlacement();

            // Le glisser-déposer se suit sur toute la fenêtre : on peut partir de la liste et finir sur la grille
            window.addEventListener('pointermove', (e) => this.glisser(e));
            window.addEventListener('pointerup', () => this.lacher());
            window.addEventListener('pointercancel', () => this.annulerGlisser());
            window.addEventListener('keydown', (e) => {
                if (e.key === 'r' || e.key === 'R') this.tourner();
                if (e.key === 'm' || e.key === 'M') sons.couper(!sons.coupe);
                if (e.key === 'Escape') this.annulerGlisser();
            });
            this.$refs.scene.addEventListener('contextmenu', (e) => {
                e.preventDefault();
                this.tourner();
            });
        },

        /* ---------------- Outils ---------------- */

        // (pas « navire » : la boucle x-for="navire in navires" cacherait cette fonction)
        parId(id) {
            return this.navires.find((n) => n.id === id);
        },
        /** Navire que je tiens (attrapé ou choisi dans la liste), ou undefined. */
        enMain() {
            return this.parId(this.glisse?.id ?? this.choisi);
        },
        /** Cases prises : mes navires posés + ceux de mes coéquipiers (grille commune en équipe). */
        casesOccupees(sauf = null) {
            return casesPrises([...this.poses.filter((n) => n.id !== sauf), ...this.allies.navires]);
        },
        /** Mon navire posé sur la case c, ou undefined. */
        navireSur(c) {
            if (c?.grille !== 'alliee') return undefined;
            return this.poses.find((n) => casesPrises([n]).has(`${c.x},${c.y}`));
        },
        choisirSuivant() {
            this.choisi = this.navires.find((n) => !n.pose)?.id ?? null;
        },
        caisseAlliee(c) {
            return this.allies.caisses.some((k) => k.x === c.x && k.y === c.y);
        },
        maCaisse(c) {
            return this.caisses.findIndex((k) => k.x === c.x && k.y === c.y);
        },

        /** Change d'étape : la caméra va sur la bonne grille. */
        allerA(etape) {
            if (!scene || this.valide) return;
            this.annulerGlisser();
            this.viser(null);
            this.erreur = null;
            this.survole = null;
            this.etape = etape;
            scene.viser(etape === 'navires' ? 'alliee' : 'ennemie');
        },

        /* ---------------- Dessin ---------------- */

        /** Met la 3D d'accord avec l'état : mes navires posés, ceux des coéquipiers (bleutés), les caisses. */
        dessiner() {
            scene.majNavires('alliee', [...this.allies.navires.map((n) => ({ ...n, allie: true })), ...this.poses.map((n) => ({ ...n }))]);
            this.poses.forEach((n) => scene.poserNavire('alliee', { ...n }));
            scene.effacerMarqueurs('ennemie');
            [...this.allies.caisses, ...this.caisses].forEach((k) => scene.ajouterCaisse('ennemie', k.x, k.y));
        },

        /** Un coéquipier vient de valider : on recharge et on redessine. */
        async rechargerAllies() {
            const { data } = await window.axios.get(urlAllies);
            this.allies = data;
            // Il a pu prendre une de mes cases pendant que je plaçais : ce navire ou cette caisse est à reposer
            const prises = casesPrises(data.navires);
            const aReposer = this.poses.filter((n) => [...casesPrises([n])].some((c) => prises.has(c)));
            aReposer.forEach((n) => this.retirer(n));
            if (aReposer.length) this.erreur = `Un coéquipier a pris cette place : repose ton ${aReposer[0].nom}.`;
            this.caisses = this.caisses.filter((k) => !this.caisseAlliee(k));
            this.dessiner();
        },

        /** Montre le navire tenu au-dessus de la case c, avec ses cases en blanc (libre) ou en rose (pris). */
        viser(c) {
            derniereCase = c;
            const navire = this.enMain();
            if (!c || !navire || this.valide) {
                if (navire && !navire.pose) scene.retirerNavire('alliee', navire);
                return scene.surligner('alliee', [], 0);
            }
            const prise = this.glisse?.prise ?? Math.floor((navire.taille - 1) / 2);
            Object.assign(navire, debutDuNavire(c, navire.taille, navire.orientation, prise, taille));
            const cases = casesDuNavire(navire.x, navire.y, navire.taille, navire.orientation);
            this.placeOk = placementValide(cases, taille, this.casesOccupees(navire.id));
            scene.poserNavire('alliee', { ...navire }, true);
            scene.surligner('alliee', cases, this.placeOk ? COULEURS.valide : COULEURS.invalide);
        },

        /** Pose le navire tenu là où il est montré. Renvoie false si la place est prise. */
        poser(navire) {
            if (!this.placeOk) return false;
            navire.pose = true;
            scene.poserNavire('alliee', { ...navire });
            const cases = casesDuNavire(navire.x, navire.y, navire.taille, navire.orientation);
            scene.animerImpact('alliee', ...cases[Math.floor(navire.taille / 2)], 'pose');
            scene.surligner('alliee', [], 0);
            this.choisirSuivant();
            return true;
        },
        retirer(navire) {
            navire.pose = false;
            scene.retirerNavire('alliee', navire);
            scene.surligner('alliee', [], 0);
            this.choisirSuivant();
        },

        /* ---------------- Souris sur la grille ---------------- */

        survoler(c) {
            if (this.valide || this.glisse) return;
            if (this.etape === 'caisses') {
                const libre = c?.grille === 'ennemie' && !this.caisseAlliee(c);
                return scene.surligner('ennemie', libre ? [[c.x, c.y]] : [], COULEURS.caisse);
            }
            const dessous = this.navireSur(c);
            this.survole = dessous?.id ?? null;
            this.viser(dessous || c?.grille !== 'alliee' ? null : c);
            if (dessous) {
                derniereCase = c;
                scene.surligner('alliee', casesDuNavire(dessous.x, dessous.y, dessous.taille, dessous.orientation), COULEURS.rate);
            }
        },

        cliquer(c) {
            if (this.valide) return;
            this.erreur = null;
            if (this.etape === 'caisses') return this.cliquerCaisse(c);
            const navire = this.enMain();
            if (c.grille !== 'alliee' || !navire) return;
            this.viser(c); // au doigt, il n'y a pas eu de survol avant le clic
            if (!this.poser(navire)) this.erreur = 'Pas de place ici : un autre navire occupe ces cases.';
        },

        cliquerCaisse(c) {
            if (c.grille !== 'ennemie') return;
            const deja = this.maCaisse(c);
            if (deja >= 0) {
                this.caisses.splice(deja, 1);
            } else if (this.caisseAlliee(c)) {
                this.erreur = 'Un coéquipier a déjà caché une caisse ici.';
            } else if (this.caissesPretes) {
                this.erreur = `Tes ${NB_CAISSES} caisses sont déjà cachées. ${this.tactile ? 'Touche' : 'Clique'} une caisse pour la reprendre.`;
            } else {
                this.caisses.push({ x: c.x, y: c.y });
                scene.animerImpact('ennemie', c.x, c.y, 'pose');
            }
            this.dessiner();
        },

        /* ---------------- Glisser-déposer ---------------- */

        attraper(navire, prise, evenement) {
            this.erreur = null;
            this.viser(null); // range le navire choisi qui suivait la souris
            this.survole = null;
            this.glisse = {
                id: navire.id,
                prise,
                origine: navire.pose ? { x: navire.x, y: navire.y, orientation: navire.orientation } : null,
                depart: { x: evenement.clientX, y: evenement.clientY },
                bouge: false, // reste false tant que c'est un simple clic
            };
        },
        /** Appui sur une carte de la liste. */
        attraperDansLaListe(navire, evenement) {
            if (!scene || this.valide || evenement.button !== 0) return;
            if (this.etape !== 'navires') this.allerA('navires');
            this.attraper(navire, Math.floor((navire.taille - 1) / 2), evenement);
        },
        /** Appui sur la grille. Renvoie true si un navire est attrapé (la caméra ne tourne pas). */
        attraperSurLaGrille(c, evenement) {
            if (this.valide || this.etape !== 'navires') return false;
            const navire = this.navireSur(c);
            if (!navire) return false;
            this.attraper(navire, Math.abs(c.x - navire.x) + Math.abs(c.y - navire.y), evenement);
            derniereCase = c;
            return true;
        },

        glisser(evenement) {
            const g = this.glisse;
            if (!g) return;
            if (!g.bouge && Math.hypot(evenement.clientX - g.depart.x, evenement.clientY - g.depart.y) < 6) return;
            g.bouge = true;
            this.parId(g.id).pose = false; // en l'air : ses cases sont libres
            this.viser(scene.caseProche(evenement, 'alliee'));
        },

        lacher() {
            const g = this.glisse;
            if (!g) return;
            const navire = this.parId(g.id);
            if (!g.bouge) {
                this.glisse = null;
                if (g.origine && derniereCase) this.tournerPose(navire, derniereCase); // clic sur un navire de la grille
                else if (!navire.pose) this.choisi = navire.id; // clic sur une carte : il suivra la souris
                return;
            }
            if (!derniereCase) this.retirer(navire); // lâché hors de la grille
            else if (!this.poser(navire)) {
                this.annulerGlisser();
                this.erreur = 'Pas de place ici : un autre navire occupe ces cases.';
            }
            this.glisse = null;
        },

        /** Échap, ou lâché sur une place prise : le navire revient où il était. */
        annulerGlisser() {
            const g = this.glisse;
            if (!g) return;
            this.glisse = null;
            if (!g.bouge) return;
            const navire = this.parId(g.id);
            if (!g.origine) return this.retirer(navire);
            Object.assign(navire, g.origine, { pose: true });
            scene.poserNavire('alliee', { ...navire });
            scene.surligner('alliee', [], 0);
        },

        /* ---------------- Tourner ---------------- */

        /** Touche R, clic droit ou bouton : tourne le navire tenu, sinon celui sous la souris. */
        tourner() {
            if (this.valide || this.etape !== 'navires' || !scene) return;
            if (this.survole && !this.glisse) return this.tournerPose(this.parId(this.survole), derniereCase);
            const navire = this.enMain();
            if (!navire || navire.pose) return;
            navire.orientation = navire.orientation === 'H' ? 'V' : 'H';
            if (derniereCase) this.viser(derniereCase);
        },
        tournerPose(navire, c) {
            const place = pivoter({ ...navire }, c, taille, this.casesOccupees(navire.id));
            if (!place) return (this.erreur = 'Pas assez de place pour tourner ici.');
            this.erreur = null;
            Object.assign(navire, place);
            scene.poserNavire('alliee', { ...navire });
            scene.surligner('alliee', casesDuNavire(navire.x, navire.y, navire.taille, navire.orientation), COULEURS.rate);
        },

        /* ---------------- Boutons ---------------- */

        /** Étape navires : replace toute la flotte (et les caisses qui manquent). Étape caisses : replace les caisses. */
        aleatoire() {
            if (!scene || this.valide) return;
            this.erreur = null;
            if (this.etape === 'navires') {
                this.navires.forEach((n) => (n.pose = false));
                for (const navire of this.navires) {
                    do {
                        Object.assign(navire, { orientation: Math.random() < 0.5 ? 'H' : 'V', x: auHasard(taille), y: auHasard(taille) });
                    } while (!placementValide(casesDuNavire(navire.x, navire.y, navire.taille, navire.orientation), taille, this.casesOccupees()));
                    navire.pose = true;
                }
                this.choisi = null;
            } else {
                this.caisses = [];
            }
            while (!this.caissesPretes) {
                const c = { x: auHasard(taille), y: auHasard(taille) };
                if (!this.caisseAlliee(c) && this.maCaisse(c) < 0) this.caisses.push(c);
            }
            this.dessiner();
        },

        toutRetirer() {
            if (!scene || this.valide) return;
            this.navires.forEach((n) => (n.pose = false));
            this.caisses = [];
            this.choisirSuivant();
            this.dessiner();
            this.allerA('navires');
        },

        /** Envoie le placement au serveur, qui revérifie tout puis lance la partie. */
        async valider() {
            if (!this.toutPret || this.envoi) return;
            this.envoi = true;
            this.erreur = null;

            try {
                const { data } = await window.axios.post(url, {
                    navires: this.navires.map((n) => ({ type_bateau_id: n.id, x: n.x, y: n.y, orientation: n.orientation })),
                    caisses: this.caisses,
                });
                this.valide = true;
                window.location = data.redirection; // vers l'écran de bataille
            } catch (e) {
                // 422 = le serveur a refusé le placement : on affiche son message
                this.erreur = e.response?.data?.message ?? 'Erreur réseau, réessaie.';
                this.envoi = false;
            }
        },
    };
}
