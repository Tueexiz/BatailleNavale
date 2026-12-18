/**
 * Page "Placement des bateaux & caisses" (maquette 07).
 * Fait le lien entre l'interface Alpine.js (boutons, liste des bateaux)
 * et la scène 3D. C'est un composant Alpine :
 *   x-data="placement({ taille: 10, flotte: [...], url: '/parties/1/placement' })"
 */
import { NB_CAISSES, casesDuNavire, placementValide } from './reglesPlacement';
import { chronoPlacement } from './chronoPlacement';

export function placement({ taille = 10, flotte, url, allies = { navires: [], caisses: [], joueurs: [] }, urlAllies = null, partieId = null, chrono = null, urlPartie = null }) {
    // La flotte vient du serveur (table types_bateaux) : { id, nom, taille }
    const FLOTTE = flotte;

    // La scène 3D est gardée HORS de l'état Alpine : Alpine rendrait réactifs
    // tous les objets Three.js, ce qui est lent et inutile.
    let scene = null;
    let COULEURS = {};

    return {
        taille,
        flotte: FLOTTE,
        orientation: 'H',
        navires: [], // bateaux posés : { nom, taille, x, y, orientation }
        caisses: [], // caisses posées : { x, y }
        allies, // ce que mes coéquipiers ont déjà validé : { navires, caisses, joueurs }
        valide: false,
        envoi: false,
        erreur: null,
        // Chrono de placement (en ligne) : compte à rebours, puis placement automatique par le serveur
        ...chronoPlacement(chrono),

        /** Index du prochain bateau à poser (null quand tout est posé). */
        get indexNavire() {
            return this.navires.length < FLOTTE.length ? this.navires.length : null;
        },
        get etape() {
            if (this.indexNavire !== null) return 'navires';
            if (this.caisses.length < NB_CAISSES) return 'caisses';
            return 'termine';
        },
        get caissesRestantes() {
            return NB_CAISSES - this.caisses.length;
        },

        // Appelée automatiquement par Alpine au chargement du composant.
        // import() dynamique : Three.js n'est téléchargé que sur cette page.
        async init() {
            const module3D = await import('./Scene3D');
            COULEURS = module3D.COULEURS;
            scene = new module3D.Scene3D(this.$refs.scene, taille);
            scene.onSurvol = (c) => this.survoler(c);
            scene.onClic = (c) => this.cliquer(c);
            this.dessinerAllies();

            // Partie en ligne : on écoute les validations des autres joueurs, et le départ de la partie
            // (quand le chrono expire, le serveur place ma flotte au hasard et démarre la partie)
            if (partieId && urlAllies) {
                window.Echo.private(`partie.${partieId}`)
                    .listen('PlacementValide', () => this.rechargerAllies())
                    .listen('PartieDemarree', () => (window.location = urlPartie))
                    .listen('PartieTerminee', (e) => (window.location = e.url));
            }
            this.demarrerChronoPlacement();

            // Touche R pour tourner le bateau
            window.addEventListener('keydown', (e) => {
                if (e.key === 'r' || e.key === 'R') this.tourner();
            });
        },

        /** Cases prises : mes navires + ceux de mes coéquipiers (grille commune en équipe). */
        casesOccupees() {
            return new Set(
                [...this.navires, ...this.allies.navires]
                    .flatMap((n) => casesDuNavire(n.x, n.y, n.taille, n.orientation))
                    .map(([x, y]) => `${x},${y}`),
            );
        },

        /** Navires (couleur bleutée) et caisses de mes coéquipiers. */
        dessinerAllies() {
            this.allies.navires.forEach((n) => scene.ajouterNavire('alliee', n.x, n.y, n.taille, n.orientation, false, true));
            this.allies.caisses.forEach((k) => scene.ajouterCaisse('ennemie', k.x, k.y));
        },

        /** Un coéquipier vient de valider : on recharge et on redessine tout. */
        async rechargerAllies() {
            const { data } = await window.axios.get(urlAllies);
            this.allies = data;
            scene.viderGrille('alliee');
            scene.viderGrille('ennemie');
            this.dessinerAllies();
            this.navires.forEach((n) => scene.ajouterNavire('alliee', n.x, n.y, n.taille, n.orientation));
            this.caisses.forEach((k) => scene.ajouterCaisse('ennemie', k.x, k.y));
        },

        survoler(c) {
            if (!c || this.valide) return scene.surligner('alliee', [], 0);

            if (this.etape === 'navires' && c.grille === 'alliee') {
                const navire = FLOTTE[this.indexNavire];
                const cases = casesDuNavire(c.x, c.y, navire.taille, this.orientation);
                const ok = placementValide(cases, taille, this.casesOccupees());
                scene.surligner('alliee', cases, ok ? COULEURS.valide : COULEURS.invalide);
            } else if (this.etape === 'caisses' && c.grille === 'ennemie') {
                scene.surligner('ennemie', [[c.x, c.y]], this.caisseLibre(c) ? COULEURS.caisse : COULEURS.invalide);
            } else {
                scene.surligner('alliee', [], 0);
            }
        },

        cliquer(c) {
            if (this.valide) return;

            if (this.etape === 'navires' && c.grille === 'alliee') {
                const navire = FLOTTE[this.indexNavire];
                const cases = casesDuNavire(c.x, c.y, navire.taille, this.orientation);
                if (!placementValide(cases, taille, this.casesOccupees())) return;

                this.navires.push({ ...navire, x: c.x, y: c.y, orientation: this.orientation });
                scene.ajouterNavire('alliee', c.x, c.y, navire.taille, this.orientation);
            } else if (this.etape === 'caisses' && c.grille === 'ennemie' && this.caisseLibre(c)) {
                this.caisses.push({ x: c.x, y: c.y });
                scene.ajouterCaisse('ennemie', c.x, c.y);
            }
            this.survoler(c);
        },

        caisseLibre(c) {
            return ![...this.caisses, ...this.allies.caisses].some((k) => k.x === c.x && k.y === c.y);
        },

        tourner() {
            this.orientation = this.orientation === 'H' ? 'V' : 'H';
        },

        /** Placement aléatoire : la flotte, puis les caisses (en évitant les coéquipiers). */
        aleatoire() {
            this.recommencer();
            for (const navire of FLOTTE) {
                let pose = false;
                while (!pose) {
                    const orientation = Math.random() < 0.5 ? 'H' : 'V';
                    const x = Math.floor(Math.random() * taille);
                    const y = Math.floor(Math.random() * taille);
                    const cases = casesDuNavire(x, y, navire.taille, orientation);
                    if (placementValide(cases, taille, this.casesOccupees())) {
                        this.navires.push({ ...navire, x, y, orientation });
                        scene.ajouterNavire('alliee', x, y, navire.taille, orientation);
                        pose = true;
                    }
                }
            }
            while (this.caisses.length < NB_CAISSES) {
                const c = { x: Math.floor(Math.random() * taille), y: Math.floor(Math.random() * taille) };
                if (this.caisseLibre(c)) {
                    this.caisses.push(c);
                    scene.ajouterCaisse('ennemie', c.x, c.y);
                }
            }
        },

        recommencer() {
            this.navires = [];
            this.caisses = [];
            this.valide = false;
            scene.viderGrille('alliee');
            scene.viderGrille('ennemie');
            this.dessinerAllies();
        },

        /** Envoie le placement au serveur, qui revérifie tout puis lance la partie. */
        async valider() {
            if (this.etape !== 'termine' || this.envoi) return;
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
