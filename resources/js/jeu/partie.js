/**
 * Écran de bataille (maquette 08). Composant Alpine :
 *   x-data="partie({ etat: {...}, urlTir: '/parties/1/tirs' })"
 *
 * Principe :
 *  1. le joueur clique une case de la grille ennemie ;
 *  2. on envoie { x, y } au serveur (le moteur PHP décide de tout) ;
 *  3. le serveur répond avec la liste des ÉVÉNEMENTS (mon tir, le tir de l'IA,
 *     une arme, une série...) et le nouvel ÉTAT complet de la partie ;
 *  4. on anime les événements un par un, puis on redessine tout depuis l'état.
 */
const attendre = (ms) => new Promise((r) => setTimeout(r, ms));

export function partie({ etat, urlTir }) {
    let scene = null; // hors de l'état Alpine (voir placement.js)
    let LETTRES = '';

    return {
        etat,
        journal: [],
        enCours: false,
        erreur: null,

        get monTour() {
            return this.etat.partie.monTour && !this.enCours;
        },
        /** Jauge de série : % jusqu'à la plus grande série (9). */
        get jaugeSerie() {
            const max = Math.max(...this.etat.series.map((s) => s.tirs_requis));
            return Math.min(100, (this.etat.moi.serie / max) * 100);
        },
        get precision() {
            return this.etat.moi.tirs ? Math.round((this.etat.moi.touches / this.etat.moi.tirs) * 100) : 0;
        },

        async init() {
            const module3D = await import('./Scene3D');
            LETTRES = module3D.LETTRES;
            this.COULEURS = module3D.COULEURS;
            scene = new module3D.Scene3D(this.$refs.scene, this.etat.partie.taille);
            scene.onSurvol = (c) => this.survoler(c);
            scene.onClic = (c) => this.tirer(c);
            this.dessiner();
            this.noter('La bataille commence. À toi de tirer !', 'info');
        },

        /** Coordonnées lisibles : (2, 4) → "C5". */
        coord(x, y) {
            return `${LETTRES[x]}${y + 1}`;
        },

        dejaVisee(x, y) {
            return this.etat.grilleEnnemie.tirs.some((t) => t.x === x && t.y === y);
        },

        survoler(c) {
            if (c && c.grille === 'ennemie' && this.monTour && !this.dejaVisee(c.x, c.y)) {
                scene.surligner('ennemie', [[c.x, c.y]], this.COULEURS.valide);
            } else {
                scene.surligner('ennemie', [], 0);
            }
        },

        async tirer(c) {
            if (c.grille !== 'ennemie' || !this.monTour || this.dejaVisee(c.x, c.y)) return;
            this.enCours = true;
            this.erreur = null;
            scene.surligner('ennemie', [], 0);

            try {
                const { data } = await window.axios.post(urlTir, { x: c.x, y: c.y });
                await this.jouerEvenements(data.evenements);
                this.etat = data.etat;
                this.dessiner();

                if (data.fin) {
                    await attendre(1800);
                    window.location = data.fin;
                }
            } catch (e) {
                this.erreur = e.response?.data?.message ?? 'Erreur réseau, réessaie.';
            } finally {
                this.enCours = false;
            }
        },

        /** Anime et raconte chaque événement envoyé par le serveur. */
        async jouerEvenements(evenements) {
            const monEquipe = this.etat.moi.equipe;
            let equipePrecedente = monEquipe;

            for (const ev of evenements) {
                const moi = ev.equipe === monEquipe;
                const grille = moi ? 'ennemie' : 'alliee';

                if (ev.type === 'tir') {
                    if (!moi && equipePrecedente === monEquipe) await attendre(700); // l'IA "réfléchit"
                    scene.animerImpact(grille, ev.x, ev.y, ev.resultat);
                    scene.ajouterMarqueur(grille, ev.x, ev.y, ev.resultat === 'caisse' ? 'caisse' : ev.resultat);
                    this.noter(this.texteTir(ev, moi), ev.resultat === 'rate' ? 'rate' : moi ? 'succes' : 'danger');
                    if (ev.caisse) this.noter(moi ? 'Caisse ramassée : pièces et XP gagnées !' : "L'IA a ramassé une de ses caisses.", 'or');
                    await attendre(180);
                } else if (ev.type === 'arme') {
                    this.noter(`${moi ? 'Ton' : 'Son'} ${ev.navire} déclenche : ${ev.nom} !`, 'arme');
                } else if (ev.type === 'serie') {
                    this.noter(`Série débloquée : ${ev.nom} — ${ev.description}`, 'serie');
                } else if (ev.type === 'tir_bonus') {
                    this.noter(`Tir bonus ! Encore à toi (${ev.restants} restant(s)).`, 'info');
                } else if (ev.type === 'fin') {
                    this.noter(ev.equipe_gagnante === monEquipe ? 'VICTOIRE ! Flotte ennemie anéantie.' : 'DÉFAITE… ta flotte est coulée.', 'info');
                }
                equipePrecedente = ev.equipe ?? equipePrecedente;
            }
        },

        texteTir(ev, moi) {
            const qui = moi ? 'Tu tires' : "L'IA tire";
            const resultat = {
                rate: "dans l'eau.",
                touche: 'TOUCHÉ !',
                coule: `COULÉ ! (${ev.navire?.nom ?? 'navire'})`,
                caisse: 'sur une caisse !',
            }[ev.resultat];
            return `${qui} en ${this.coord(ev.x, ev.y)} : ${resultat}`;
        },

        noter(texte, genre) {
            this.journal.unshift({ id: Date.now() + Math.random(), texte, genre });
            this.journal = this.journal.slice(0, 40);
        },

        /** Redessine les deux grilles à partir de l'état envoyé par le serveur. */
        dessiner() {
            const { flotte, grilleAlliee, grilleEnnemie } = this.etat;
            scene.viderGrille('alliee');
            scene.viderGrille('ennemie');

            // Ma grille : ma flotte + les tirs de l'IA
            flotte.forEach((n) => scene.ajouterNavire('alliee', n.x, n.y, n.taille, n.orientation, n.coule));
            grilleAlliee.tirs.forEach((t) => scene.ajouterMarqueur('alliee', t.x, t.y, t.resultat));

            // Grille ennemie : navires coulés, mes caisses, mes tirs, les cases révélées
            grilleEnnemie.naviresCoules.forEach((n) => scene.ajouterNavire('ennemie', n.x, n.y, n.taille, n.orientation, true));
            grilleEnnemie.caisses.filter((k) => !k.recuperee).forEach((k) => scene.ajouterCaisse('ennemie', k.x, k.y));
            grilleEnnemie.revelees
                .filter((r) => !this.dejaVisee(r.x, r.y))
                .forEach((r) => scene.ajouterMarqueur('ennemie', r.x, r.y, r.occupe ? 'revele_occupe' : 'revele_vide'));
            grilleEnnemie.tirs.forEach((t) => scene.ajouterMarqueur('ennemie', t.x, t.y, t.resultat));
        },
    };
}
