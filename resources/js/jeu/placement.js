/**
 * Page "Placement des bateaux & caisses" (maquette 07).
 * Fait le lien entre l'interface Alpine.js (boutons, liste des bateaux)
 * et la scène 3D. C'est un composant Alpine :
 *   x-data="placement({ taille: 10, flotte: [...], url: '/parties/1/placement' })"
 */
import { NB_CAISSES, casesDuNavire, placementValide } from './reglesPlacement';

export function placement({ taille = 10, flotte, url }) {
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
        valide: false,
        envoi: false,
        erreur: null,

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

            // Touche R pour tourner le bateau
            window.addEventListener('keydown', (e) => {
                if (e.key === 'r' || e.key === 'R') this.tourner();
            });
        },

        casesOccupees() {
            return new Set(
                this.navires.flatMap((n) => casesDuNavire(n.x, n.y, n.taille, n.orientation)).map(([x, y]) => `${x},${y}`),
            );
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
            return !this.caisses.some((k) => k.x === c.x && k.y === c.y);
        },

        tourner() {
            this.orientation = this.orientation === 'H' ? 'V' : 'H';
        },

        /** Placement aléatoire de la flotte (pratique pour tester, et pour l'IA plus tard). */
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
        },

        recommencer() {
            this.navires = [];
            this.caisses = [];
            this.valide = false;
            scene.viderGrille('alliee');
            scene.viderGrille('ennemie');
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
