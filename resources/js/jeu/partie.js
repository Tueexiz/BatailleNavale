/**
 * Écran de bataille (maquette 08). Composant Alpine :
 *   x-data="partie({ etat: {...}, urlTir: '/parties/1/tirs', urlEtat: '/parties/1/etat' })"
 *
 * Principe :
 *  1. le joueur clique une case de la grille ennemie ;
 *  2. on envoie { x, y } au serveur (le moteur PHP décide de tout) ;
 *  3. le serveur répond avec la liste des ÉVÉNEMENTS (mon tir, le tir de l'IA,
 *     une arme, une série...) et le nouvel ÉTAT complet de la partie ;
 *  4. on anime les événements un par un, puis on redessine tout depuis l'état.
 *
 * EN LIGNE (1v1 ou équipes), les tirs des AUTRES joueurs arrivent par Reverb
 * (événement TirEffectue sur le canal privé "partie.{id}") :
 *  5. on anime les événements reçus (ils ne contiennent que des infos publiques) ;
 *  6. puis on recharge MON état avec GET /parties/{id}/etat.
 * Mon propre tir ne me revient pas par Reverb (le serveur l'envoie "aux autres"
 * grâce à l'en-tête X-Socket-ID) : pas de double animation.
 */
const attendre = (ms) => new Promise((r) => setTimeout(r, ms));
/** « de Moussaillon », mais « d'Amiral » (élision devant une voyelle). */
const de = (nom) => (/^[aeiouyhàâéèêîôû]/i.test(nom) ? `d'${nom}` : `de ${nom}`);

export function partie({ etat, urlTir, urlEtat }) {
    let scene = null; // hors de l'état Alpine (voir placement.js)
    let nomColonne = null;
    // File d'attente des tirs reçus : on les anime l'un après l'autre, jamais en même temps
    let file = Promise.resolve();

    return {
        etat,
        journal: [],
        enCours: false,
        erreur: null,

        get monTour() {
            return this.etat.partie.monTour && !this.enCours;
        },
        get enLigne() {
            return this.etat.partie.mode !== 'ia';
        },
        /** Texte de l'indicateur de tour. */
        get texteTour() {
            const actif = this.etat.partie.joueurActif;
            if (this.etat.partie.statut === 'terminee') return 'Partie terminée';
            if (this.monTour) return 'À toi de jouer';
            if (!actif) return '…';
            if (!this.enLigne) return "L'IA vise…";
            if (actif.equipe === this.etat.moi.equipe) return `Tour ${de(actif.nom)} (allié)`;
            return this.etat.partie.mode === 'joueur' ? "Tour de l'adversaire" : `Tour ${de(actif.nom)}`;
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
            nomColonne = module3D.nomColonne;
            this.COULEURS = module3D.COULEURS;
            scene = new module3D.Scene3D(this.$refs.scene, this.etat.partie.taille);
            scene.onSurvol = (c) => this.survoler(c);
            scene.onClic = (c) => this.tirer(c);
            this.dessiner();
            this.noter(this.monTour ? 'La bataille commence. À toi de tirer !' : `La bataille commence. ${this.texteTour}`, 'info');

            if (this.enLigne) this.ecouter();
        },

        /** Abonnement au canal privé de la partie (seuls les participants y ont droit). */
        ecouter() {
            window.Echo.private(`partie.${this.etat.partie.id}`)
                // Une fois abonné, on recharge l'état : un tir a pu partir pendant le chargement de la page
                .subscribed(() => (file = file.then(() => this.rechargerEtat())))
                .listen('TirEffectue', (e) => (file = file.then(() => this.recevoirTir(e))))
                .listen('PartieTerminee', async (e) => {
                    this.noter(`${e.par} a abandonné.`, 'info');
                    await attendre(1500);
                    window.location = e.url;
                });
        },

        /** Un autre joueur (ou une IA) a tiré : on anime, puis on recharge mon état. */
        async recevoirTir(e) {
            this.enCours = true;
            try {
                await this.jouerEvenements(e.evenements);
                await this.rechargerEtat();
                if (e.fin) {
                    await attendre(1800);
                    window.location = e.fin;
                }
            } finally {
                this.enCours = false;
            }
        },

        async rechargerEtat() {
            const { data } = await window.axios.get(urlEtat);
            this.etat = data;
            this.dessiner();
        },

        /** Coordonnées lisibles : (2, 4) → "C5". */
        coord(x, y) {
            return `${nomColonne(x)}${y + 1}`;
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
                // X-Socket-ID : identifie ma connexion Reverb, pour que le serveur ne me renvoie pas mon propre tir
                const entetes = window.Echo?.socketId() ? { 'X-Socket-ID': window.Echo.socketId() } : {};
                const { data } = await window.axios.post(urlTir, { x: c.x, y: c.y }, { headers: entetes });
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

        /** Anime et raconte chaque événement (de ma réponse HTTP ou reçu par Reverb). */
        async jouerEvenements(evenements) {
            const monEquipe = this.etat.moi.equipe;
            let equipePrecedente = monEquipe;
            // En équipe, un tour peut contenir des dizaines de tirs (IA) : on accélère pour rester sous ~3 s
            const nbTirs = evenements.filter((ev) => ev.type === 'tir').length;
            const pause = this.enLigne ? Math.max(60, Math.min(350, 3000 / nbTirs)) : 180;

            for (const ev of evenements) {
                const monCamp = ev.equipe === monEquipe; // moi ou un coéquipier
                const grille = monCamp ? 'ennemie' : 'alliee'; // mon camp tire sur la grille ennemie

                if (ev.type === 'tir') {
                    if (!this.enLigne && !monCamp && equipePrecedente === monEquipe) await attendre(700); // l'IA "réfléchit"
                    scene.animerImpact(grille, ev.x, ev.y, ev.resultat);
                    scene.ajouterMarqueur(grille, ev.x, ev.y, ev.resultat === 'caisse' ? 'caisse' : ev.resultat);
                    this.noter(this.texteTir(ev), ev.resultat === 'rate' ? 'rate' : monCamp ? 'succes' : 'danger');
                    if (ev.caisse) this.noter(this.texteCaisse(ev), 'or');
                    await attendre(pause);
                } else if (ev.type === 'arme') {
                    this.noter(`${this.qui(ev)} : ${ev.navire} déclenche ${ev.nom} !`, 'arme');
                } else if (ev.type === 'serie') {
                    this.noter(`Série débloquée par ${this.qui(ev)} : ${ev.nom} — ${ev.description}`, 'serie');
                } else if (ev.type === 'tir_bonus') {
                    this.noter(`Tir bonus pour ${this.qui(ev)} (${ev.restants} restant(s)).`, 'info');
                } else if (ev.type === 'fin') {
                    const victoire = ev.equipe_gagnante === monEquipe;
                    const perdus = this.etat.partie.mode === 'equipe' ? 'ton équipe est coulée' : 'ta flotte est coulée';
                    this.noter(victoire ? 'VICTOIRE ! Flotte ennemie anéantie.' : `DÉFAITE… ${perdus}.`, 'info');
                }
                equipePrecedente = ev.equipe ?? equipePrecedente;
            }
        },

        /** « Toi », « Moussaillon (allié) », « Amiral » ou « L'IA ». */
        qui(ev) {
            if (ev.tireur === this.etat.moi.nom) return 'Toi';
            if (!this.enLigne) return "L'IA";
            return ev.equipe === this.etat.moi.equipe ? `${ev.tireur} (allié)` : ev.tireur;
        },

        texteTir(ev) {
            const qui = this.qui(ev);
            const verbe = qui === 'Toi' ? 'Tu tires' : `${qui} tire`;
            const resultat = {
                rate: "dans l'eau.",
                touche: 'TOUCHÉ !',
                coule: `COULÉ ! (${ev.navire?.nom ?? 'navire'})`,
                caisse: 'sur une caisse !',
            }[ev.resultat];
            return `${verbe} en ${this.coord(ev.x, ev.y)} : ${resultat}`;
        },

        texteCaisse(ev) {
            const qui = this.qui(ev);
            if (qui === 'Toi') return 'Caisse ramassée : pièces et XP gagnées !';
            return ev.equipe === this.etat.moi.equipe ? `${qui} ramasse une caisse de l'équipe.` : `${qui} a ramassé une de ses caisses.`;
        },

        noter(texte, genre) {
            this.journal.unshift({ id: Date.now() + Math.random(), texte, genre });
            this.journal = this.journal.slice(0, 40);
        },

        /** Redessine les deux grilles à partir de l'état envoyé par le serveur. */
        dessiner() {
            const { flotte, flotteAlliee, grilleAlliee, grilleEnnemie } = this.etat;
            scene.viderGrille('alliee');
            scene.viderGrille('ennemie');

            // Ma grille : ma flotte, celle de mes coéquipiers (en bleu) + les tirs adverses
            flotte.forEach((n) => scene.ajouterNavire('alliee', n.x, n.y, n.taille, n.orientation, n.coule));
            (flotteAlliee ?? []).forEach((n) => scene.ajouterNavire('alliee', n.x, n.y, n.taille, n.orientation, n.coule, true));
            grilleAlliee.tirs.forEach((t) => scene.ajouterMarqueur('alliee', t.x, t.y, t.resultat));

            // Grille ennemie : navires coulés, les caisses de mon équipe, nos tirs, les cases révélées
            grilleEnnemie.naviresCoules.forEach((n) => scene.ajouterNavire('ennemie', n.x, n.y, n.taille, n.orientation, true));
            grilleEnnemie.caisses.filter((k) => !k.recuperee).forEach((k) => scene.ajouterCaisse('ennemie', k.x, k.y));
            grilleEnnemie.revelees
                .filter((r) => !this.dejaVisee(r.x, r.y))
                .forEach((r) => scene.ajouterMarqueur('ennemie', r.x, r.y, r.occupe ? 'revele_occupe' : 'revele_vide'));
            grilleEnnemie.tirs.forEach((t) => scene.ajouterMarqueur('ennemie', t.x, t.y, t.resultat));
        },
    };
}
