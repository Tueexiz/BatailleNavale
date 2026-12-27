/**
 * Écran de bataille (maquette 08). Composant Alpine :
 *   x-data="partie({ etat: {...}, urlTir: '/parties/1/tirs', urlEtat: '/parties/1/etat' })"
 *
 * Principe :
 *  1. le joueur clique une case de la grille ennemie ;
 *  2. on envoie { x, y } au serveur (le moteur PHP décide de tout) ;
 *  3. le serveur répond avec la liste des ÉVÉNEMENTS (mon tir, le tir de l'IA,
 *     une arme, une série...) et le nouvel ÉTAT complet de la partie ;
 *  4. on anime les événements un par un (la caméra suit l'action : grille ennemie quand
 *     mon camp tire, ma flotte quand l'adversaire tire), puis on redessine depuis l'état.
 *
 * EN LIGNE (1v1 ou équipes), les tirs des AUTRES joueurs arrivent par Reverb
 * (événement TirEffectue sur le canal privé "partie.{id}") :
 *  5. on anime les événements reçus (ils ne contiennent que des infos publiques) ;
 *  6. puis on recharge MON état avec GET /parties/{id}/etat.
 * Mon propre tir ne me revient pas par Reverb (le serveur l'envoie "aux autres"
 * grâce à l'en-tête X-Socket-ID) : pas de double animation.
 *
 * CHRONO (en ligne seulement) : le serveur envoie l'échéance du tour (finTourAt)
 * et SON heure (maintenant). L'horloge du navigateur peut être fausse : on calcule
 * le décalage une fois, puis le compte à rebours = finTourAt − (heure locale + décalage).
 * À 0, on prévient le serveur (POST temps-ecoule) : c'est LUI qui vérifie et passe le tour.
 *
 * PRÉSENCE : toutes les 15 s, un « heartbeat » (POST presence) dit au serveur que
 * je suis là. Le serveur répond qui est déconnecté et si je peux réclamer la victoire.
 */
import { quandLaPageSeFerme, quandLeJoueurRevient } from '../presence';
import { sons } from './anime/Sons';
import { chargement } from './chargement';
import { iconeNavire } from './modeles';
import { GRAND_ECRAN, placeLibre } from './placeLibre';
import { casesDuNavire } from './reglesPlacement';

const CALME = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const attendre = (ms) => new Promise((r) => setTimeout(r, ms));
/** « de Moussaillon », mais « d'Amiral » (élision devant une voyelle). */
const de = (nom) => (/^[aeiouyhàâéèêîôû]/i.test(nom) ? `d'${nom}` : `de ${nom}`);

export function partie({ etat, urlTir, urlEtat, urlTempsEcoule, urlPresence, urlForfait }) {
    let scene = null; // hors de l'état Alpine (voir placement.js)
    let nomColonne = null;
    // File d'attente des tirs reçus : on les anime l'un après l'autre, jamais en même temps
    let file = Promise.resolve();
    // Le joueur a-t-il bougé la souris ou tapé au clavier depuis le dernier heartbeat ?
    let interaction = true;
    // Heure du dernier appel « temps écoulé » (on ne réessaie pas plus d'une fois toutes les 3 s)
    let dernierAppelTempsEcoule = 0;

    return {
        etat,
        journal: [],
        enCours: false,
        erreur: null,
        decalage: 0, // horloge du serveur − horloge du navigateur (en ms)
        maintenant: Date.now(), // mis à jour 4 fois par seconde (pour les comptes à rebours)
        connectes: null, // participants qui ont la page ouverte (canal de présence) ; null = pas encore connu
        forfaitEnCours: false,
        vue: 'ennemie', // ce que montre la caméra : 'ennemie' ou 'alliee'
        feu: false, // mon propre tir est en cours
        cible: null, // case sous la souris, ex. "C5"
        annonce: null, // grand message bref au centre : { texte, genre, id }
        fin: null, // 'victoire' ou 'defaite' : écran de fin
        cinema: localStorage.getItem('camera-cinema') === '1', // la caméra suit mes obus (choix du joueur)
        aide: null, // numéro de la bulle d'aide affichée (null = fermée)
        iconeNavire,
        ...chargement(), // écran de chargement
        panneau: null, // ce qui est ouvert par-dessus la mer : 'journal', 'menu' ou 'flottes' (téléphone)
        tactile: window.matchMedia('(pointer: coarse)').matches, // au doigt : on adapte la consigne
        filtre: 'tous', // journal : 'tous', 'nous' ou 'eux'
        tousLesTours: false, // en équipe : la liste complète des joueurs est dépliée
        son: !sons.coupe,
        film: false, // le tir gagnant est filmé : l'interface s'efface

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
            if (this.feu) return 'Feu !'; // mon tir est en train d'être animé
            if (!actif) return '…';
            if (!this.enLigne) return "L'IA vise…";
            if (actif.equipe === this.etat.moi.equipe) return `Tour ${de(actif.nom)} (allié)`;
            return this.etat.partie.mode === 'joueur' ? "Tour de l'adversaire" : `Tour ${de(actif.nom)}`;
        },
        /** Jauge de série : % jusqu'à la plus grande série (9). */
        get jaugeSerie() {
            const max = Math.max(...this.etat.series.map((s) => s.tirs_requis));
            return Math.min(100, ((this.etat.moi.serie ?? 0) / max) * 100); // null = brouillé
        },
        get precision() {
            if (this.etat.moi.touches === null) return '?'; // brouillé : le serveur ne dit rien
            return (this.etat.moi.tirs ? Math.round((this.etat.moi.touches / this.etat.moi.tirs) * 100) : 0) + '%';
        },

        /* ---------------- Les deux flottes (panneaux) ---------------- */

        /** Pour chaque case de mon navire : est-elle touchée ? ex. [false, true, false] */
        degats(navire) {
            const touches = new Set(this.etat.grilleAlliee.tirs.filter((t) => t.resultat !== 'rate').map((t) => `${t.x},${t.y}`));
            return casesDuNavire(navire.x, navire.y, navire.taille, navire.orientation).map(([x, y]) => navire.coule || touches.has(`${x},${y}`));
        },
        /**
         * Navires ennemis à trouver. Tout le monde a la même flotte : je connais donc les types
         * ennemis sans rien demander au serveur (il ne révèle que les navires coulés).
         */
        get flotteEnnemie() {
            const total = this.adversaires.length;
            return this.etat.flotte.map(({ nom, taille }) => {
                const coules = this.etat.grilleEnnemie.naviresCoules.filter((n) => n.nom === nom).length;
                return { nom, taille, total, restants: total - coules };
            });
        },
        get ennemisRestants() {
            return this.flotteEnnemie.reduce((somme, n) => somme + n.restants, 0);
        },
        /** Prochaine série à débloquer (null quand elles le sont toutes). */
        get prochaineSerie() {
            return this.etat.series.find((s) => s.tirs_requis > (this.etat.moi.serie ?? 0)) ?? null;
        },

        /* ---------------- Journal ---------------- */

        /** Les trois derniers tirs, toutes équipes confondues. */
        get derniersCoups() {
            return this.journal.filter((l) => l.coup).slice(0, 3);
        },
        get journalFiltre() {
            if (this.filtre === 'tous') return this.journal;
            return this.journal.filter((l) => l.coup && l.coup.nous === (this.filtre === 'nous'));
        },
        /** Un tir, sous une forme que l'interface sait montrer. */
        decrireCoup(ev) {
            const nous = ev.equipe === this.etat.moi.equipe;
            return {
                x: ev.x, y: ev.y, nous,
                grille: nous ? 'ennemie' : 'alliee',
                case: this.coord(ev.x, ev.y),
                qui: this.qui(ev),
                resultat: ev.resultat,
                texte: { rate: 'Raté', touche: 'Touché', coule: ev.navire ? `${ev.navire.nom} coulé` : 'Coulé', caisse: 'Caisse', brouille: 'Résultat brouillé' }[ev.resultat],
            };
        },
        /** Survol d'une ligne du journal : sa case s'allume sur la grille. null : on éteint. */
        montrerCase(coup) {
            if (coup) scene?.surligner(coup.grille, [[coup.x, coup.y]], this.COULEURS.valide);
            else scene?.surligner('ennemie', [], 0);
        },
        allerVoir(coup) {
            this.regarder(coup.grille).then(() => this.montrerCase(coup));
        },
        ouvrir(panneau) {
            this.panneau = this.panneau === panneau ? null : panneau;
            const fermer = { journal: 'fermerJournal', flottes: 'fermerFlottes' }[this.panneau];
            if (fermer) this.$nextTick(() => this.$refs[fermer].focus());
            scene?.viser(this.vue, true); // la grille se décale pour rester entière à côté du journal
        },
        /** Échap ou bouton Fermer : le clavier revient au bouton qui avait ouvert. */
        fermerPanneau() {
            if (!this.panneau) return;
            const bouton = this.$refs[{ journal: 'boutonJournal', menu: 'boutonMenu', flottes: 'boutonFlottes' }[this.panneau]];
            this.panneau = null;
            scene?.viser(this.vue, true);
            bouton?.focus();
        },
        basculerSon() {
            this.son = !this.son;
            sons.couper(!this.son);
        },
        /** En ligne : qui joue maintenant, puis qui suit (les flottes coulées ne jouent plus). */
        get prochainsTours() {
            const vivants = this.etat.participants.filter((p) => !p.flotteCoulee);
            const i = Math.max(0, vivants.findIndex((p) => p.id === this.etat.partie.joueurActif?.id));
            return [...vivants.slice(i), ...vivants.slice(0, i)].slice(0, 4);
        },

        /* ---------------- Caméra et messages ---------------- */

        /** Tourne la caméra vers une grille. */
        regarder(vue) {
            this.vue = vue;
            return scene?.viser(vue);
        },
        basculerCinema() {
            this.cinema = !this.cinema;
            localStorage.setItem('camera-cinema', this.cinema ? '1' : '0');
            if (scene) scene.cinema = this.cinema;
        },
        /** Mon tour : la grille ennemie. Sinon : ma flotte. */
        regarderSelonLeTour() {
            this.regarder(this.etat.partie.monTour || this.etat.partie.statut === 'terminee' ? 'ennemie' : 'alliee');
        },
        /** Grand message bref au centre de l'écran. */
        annoncer(texte, genre) {
            const id = Math.random();
            this.annonce = { texte, genre, id };
            setTimeout(() => this.annonce?.id === id && (this.annonce = null), 1500);
        },
        fermerAide() {
            this.aide = null;
            localStorage.setItem('aide-bataille', 'vue');
        },

        /* ---------------- Chrono ---------------- */

        /** L'heure du SERVEUR, estimée à partir de l'horloge du navigateur. */
        heureServeur() {
            return this.maintenant + this.decalage;
        },
        get avecChrono() {
            return this.etat.partie.statut === 'en_cours' && this.etat.partie.finTourAt !== null;
        },
        get secondesRestantes() {
            if (!this.avecChrono) return null;
            return Math.max(0, (this.etat.partie.finTourAt - this.heureServeur()) / 1000);
        },
        /** Largeur de la barre du chrono (100 % = tour complet). */
        get pourcentageChrono() {
            return Math.min(100, (this.secondesRestantes / this.etat.partie.dureeTour) * 100);
        },
        /** Chrono réduit par la série « Pression » ? */
        get chronoReduit() {
            return this.etat.partie.dureeTour < this.etat.reglages.dureeTourNormale;
        },

        /** Appelé 4 fois par seconde. À 0, on demande au serveur de passer le tour. */
        tic() {
            this.maintenant = Date.now();
            if (this.avecChrono && this.secondesRestantes === 0 && Date.now() - dernierAppelTempsEcoule > 3000) {
                dernierAppelTempsEcoule = Date.now();
                file = file.then(() => this.signalerTempsEcoule());
            }
            // Le compte à rebours du forfait arrive à 0 : on redemande l'avis du serveur
            if (this.adversaireDeconnecte && !this.etat.forfait.possible && this.secondesAvantForfait === 0 && Date.now() - this.dernierePresence > 3000) {
                this.envoyerPresence();
            }
        },

        /**
         * Le chrono est à 0. Plusieurs navigateurs peuvent appeler en même temps :
         * le serveur ne passe le tour qu'une fois (les autres reçoivent une erreur 422, qu'on ignore).
         */
        async signalerTempsEcoule() {
            if (!this.avecChrono || this.secondesRestantes > 0) return; // entre-temps, le tour a changé
            try {
                const { data } = await window.axios.post(urlTempsEcoule, {}, { headers: this.entetesSocket() });
                this.enCours = true;
                await this.jouerEvenements(data.evenements);
                this.recevoirEtat(data.etat);
                this.regarderSelonLeTour();
                if (data.fin) {
                    await attendre(1800);
                    window.location = data.fin;
                }
            } catch (e) {
                // 422 : trop tôt pour le serveur, ou un autre joueur a été plus rapide (TourPasse arrive)
            } finally {
                this.enCours = false;
            }
        },

        /* ---------------- Présence et forfait ---------------- */

        /** Heartbeat : « je suis là » (+ ai-je vraiment fait quelque chose ?). */
        async envoyerPresence() {
            this.dernierePresence = Date.now();
            try {
                const { data } = await window.axios.post(urlPresence, { actif: interaction });
                interaction = false;
                this.decalage = data.maintenant - Date.now();
                this.etat.forfait = data.forfait;
                // On ne met à jour QUE la présence des participants (le reste vient de /etat)
                data.participants.forEach((info) => Object.assign(this.etat.participants.find((p) => p.id === info.id) ?? {}, info));
            } catch (e) {
                // réseau coupé : on réessaiera au prochain battement
            }
        },
        dernierePresence: 0,

        /**
         * Ce participant SEMBLE absent : le serveur le dit, OU sa page n'est plus ouverte
         * (canal de présence), OU plus de heartbeat depuis 2 intervalles et demi.
         * (Affichage seulement : pour le forfait, c'est le serveur qui décide.)
         */
        sembleAbsent(p) {
            if (p.estIa) return false;
            if (p.deconnecte) return true;
            if (this.connectes && !this.connectes.includes(p.id)) return true;
            const silence = this.heureServeur() - (p.derniereActivite ?? this.heureServeur());
            return silence > 2.5 * this.etat.reglages.intervallePresence * 1000;
        },
        get adversaires() {
            return this.etat.participants.filter((p) => p.equipe !== this.etat.moi.equipe);
        },
        /** Toute l'équipe adverse semble partie (et ce sont des humains : une IA ne part jamais). */
        get adversaireDeconnecte() {
            return this.enLigne && this.avecChrono && this.etat.forfait?.possibleA != null && this.adversaires.every((p) => this.sembleAbsent(p));
        },
        get secondesAvantForfait() {
            return Math.max(0, Math.ceil((this.etat.forfait.possibleA - this.heureServeur()) / 1000));
        },
        get forfaitPret() {
            return this.etat.forfait.possible || this.secondesAvantForfait === 0;
        },
        get texteDeconnexion() {
            if (this.etat.partie.mode === 'equipe') return "L'équipe adverse est déconnectée";
            return 'Adversaire déconnecté';
        },

        /** Le serveur vérifie que tous mes adversaires sont bien déconnectés, puis me donne la victoire. */
        async reclamerForfait() {
            this.forfaitEnCours = true;
            this.erreur = null;
            try {
                const { data } = await window.axios.post(urlForfait);
                window.location = data.url;
            } catch (e) {
                this.erreur = e.response?.data?.message ?? 'Erreur réseau, réessaie.';
                this.envoyerPresence();
            } finally {
                this.forfaitEnCours = false;
            }
        },

        async init() {
            this.vue = this.etat.partie.monTour ? 'ennemie' : 'alliee';
            await this.charger((module3D) => {
                nomColonne = module3D.nomColonne;
                this.COULEURS = module3D.COULEURS;
                const ambiance = module3D.ambianceDe(this.etat.partie.id);
                scene = new module3D.Scene3D(this.$refs.scene, this.etat.partie.taille, {
                    vue: this.vue,
                    ecart: 6,
                    ambiance,
                    // Place prise par les panneaux, en pixels (grand écran : un panneau de chaque côté)
                    marges: () => {
                        const droite = this.panneau === 'journal' ? 400 : 264; // le journal ouvert est plus large
                        return window.innerWidth >= GRAND_ECRAN ? { haut: 128, bas: 70, gauche: 264, droite } : placeLibre(this.$refs);
                    },
                });
                sons.demarrer(module3D.AMBIANCES[ambiance].sons);
                scene.onSurvol = (c) => this.survoler(c);
                scene.onClic = (c) => this.tirer(c);
                scene.cinema = this.cinema;
                this.dessiner();
                return scene;
            }, { style: 'combat', numero: this.etat.partie.id, jouer: this.etat.historique.length < 3 }); // en ligne, l'adversaire a pu tirer pendant mon chargement
            file = this.filmFini(); // les tirs reçus pendant le film sont montrés juste après
            // Les tirs déjà joués (page rechargée, partie reprise), du plus ancien au plus récent
            [...this.etat.historique].reverse().forEach((t) => this.noter(this.texteTir(t), 'info', this.decrireCoup(t)));
            this.noter(this.monTour ? 'La bataille commence. À toi de tirer !' : `La bataille commence. ${this.texteTour}`, 'info');
            if (this.etat.moi.placementAuto) {
                this.noter('Temps de placement écoulé : ta flotte et tes caisses ont été placées au hasard.', 'danger');
            }
            this.decalage = this.etat.partie.maintenant - Date.now();
            // Première partie : bulles d'aide, une fois « Au combat » terminé (sinon elles cachent le film)
            this.filmFini().then(() => !localStorage.getItem('aide-bataille') && (this.aide = 0));
            window.addEventListener('keydown', (e) => {
                if (e.key.toLowerCase() === 'v') this.regarder(this.vue === 'ennemie' ? 'alliee' : 'ennemie');
                if (e.key.toLowerCase() === 'm') this.basculerSon();
                if (e.key.toLowerCase() === 'j') this.ouvrir('journal');
                if (e.key === 'Escape') this.fermerPanneau();
            });

            if (this.enLigne) {
                this.ecouter();
                // Chrono : 4 rafraîchissements par seconde suffisent pour une barre fluide
                setInterval(() => this.tic(), 250);
                // Heartbeat tout de suite, puis toutes les 15 s
                ['pointermove', 'pointerdown', 'keydown', 'wheel'].forEach((nom) =>
                    window.addEventListener(nom, () => (interaction = true), { passive: true }),
                );
                this.envoyerPresence();
                setInterval(() => this.envoyerPresence(), this.etat.reglages.intervallePresence * 1000);
                // Mise en veille : l'onglet caché ralentit les timers. Au retour, heartbeat + état à jour
                quandLeJoueurRevient(() => {
                    this.envoyerPresence();
                    file = file.then(() => this.rechargerEtat());
                });
                // Fermeture de l'onglet : départ propre (le serveur ne laisse que 10 s pour revenir)
                quandLaPageSeFerme(urlPresence);
            }
        },

        /** Remplace l'état par celui du serveur (et recale l'horloge). */
        recevoirEtat(nouvelEtat) {
            const etaitBrouille = this.etat.moi.brouille;
            if (this.enLigne && nouvelEtat.partie.monTour && !this.etat.partie.monTour) sons.jouer('cloche'); // à moi de jouer
            this.etat = nouvelEtat;
            this.decalage = nouvelEtat.partie.maintenant - Date.now();
            if (etaitBrouille && !nouvelEtat.moi.brouille) {
                this.noter('Brouillage terminé : les résultats de tes tirs sont révélés.', 'serie');
            }
            this.dessiner();
        },

        /** Un événement reçu par Reverb annonce la nouvelle échéance : on l'affiche tout de suite. */
        nouvelleEcheance(e) {
            if (e.finTourAt === undefined) return;
            this.etat.partie.finTourAt = e.finTourAt;
            this.decalage = e.maintenant - Date.now();
        },

        entetesSocket() {
            // X-Socket-ID : identifie ma connexion Reverb, pour que le serveur ne me renvoie pas mon propre événement
            return window.Echo?.socketId() ? { 'X-Socket-ID': window.Echo.socketId() } : {};
        },

        /** Abonnement au canal privé de la partie (seuls les participants y ont droit). */
        ecouter() {
            window.Echo.private(`partie.${this.etat.partie.id}`)
                // Une fois abonné, on recharge l'état : un tir a pu partir pendant le chargement de la page
                .subscribed(() => (file = file.then(() => this.rechargerEtat())))
                .listen('TirEffectue', (e) => {
                    this.nouvelleEcheance(e);
                    file = file.then(() => this.recevoirTir(e));
                })
                // Un tour est passé (chrono écoulé) : même traitement qu'un tir reçu
                .listen('TourPasse', (e) => {
                    this.nouvelleEcheance(e);
                    file = file.then(() => this.recevoirTir(e));
                })
                .listen('PartieTerminee', async (e) => {
                    const textes = {
                        forfait: `${e.par} a réclamé la victoire par forfait.`,
                        abandon: `${e.par} a abandonné.`,
                        abandonnee: 'Partie abandonnée par tous les joueurs : terminée sans vainqueur.',
                    };
                    this.noter(textes[e.raison] ?? 'Partie terminée.', 'info');
                    await attendre(1500);
                    window.location = e.url;
                });

            // Canal de PRÉSENCE : affichage instantané de « déconnecté / reconnecté ».
            // On redemande alors l'avis du serveur (heartbeat), qui seul décide du forfait.
            window.Echo.join(`partie.${this.etat.partie.id}`)
                .here((membres) => (this.connectes = membres.map((m) => m.participantId)))
                .joining((m) => {
                    this.connectes = [...(this.connectes ?? []), m.participantId];
                    this.envoyerPresence();
                })
                .leaving((m) => {
                    this.connectes = (this.connectes ?? []).filter((id) => id !== m.participantId);
                    this.envoyerPresence();
                });
        },

        /** Un autre joueur (ou une IA) a tiré : on anime, puis on recharge mon état. */
        async recevoirTir(e) {
            this.enCours = true;
            try {
                await this.jouerEvenements(e.evenements);
                await this.rechargerEtat();
                this.regarderSelonLeTour();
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
            this.recevoirEtat(data);
        },

        /** Coordonnées lisibles : (2, 4) → "C5". */
        coord(x, y) {
            return `${nomColonne(x)}${y + 1}`;
        },

        dejaVisee(x, y) {
            return this.etat.grilleEnnemie.tirs.some((t) => t.x === x && t.y === y);
        },

        survoler(c) {
            this.cible = c?.grille === 'ennemie' && !this.dejaVisee(c.x, c.y) ? this.coord(c.x, c.y) : null;
            if (c && c.grille === 'ennemie' && this.monTour && !this.dejaVisee(c.x, c.y)) {
                scene.surligner('ennemie', [[c.x, c.y]], this.COULEURS.valide);
            } else {
                scene.surligner('ennemie', [], 0);
            }
        },

        async tirer(c) {
            if (c.grille !== 'ennemie' || !this.monTour) return;
            if (this.dejaVisee(c.x, c.y)) return this.annoncer('Case déjà visée', 'info');
            this.enCours = this.feu = true;
            this.erreur = null;
            this.cible = null;
            scene.surligner('ennemie', [], 0);

            try {
                const { data } = await window.axios.post(urlTir, { x: c.x, y: c.y }, { headers: this.entetesSocket() });
                await this.jouerEvenements(data.evenements);
                this.recevoirEtat(data.etat);
                this.regarderSelonLeTour();

                if (data.fin) {
                    await attendre(1800);
                    window.location = data.fin;
                }
            } catch (e) {
                this.erreur = e.response?.data?.message ?? 'Erreur réseau, réessaie.';
            } finally {
                this.enCours = this.feu = false;
            }
        },

        /** Anime et raconte chaque événement (de ma réponse HTTP ou reçu par Reverb). */
        async jouerEvenements(evenements) {
            const monEquipe = this.etat.moi.equipe;
            let equipePrecedente = monEquipe;
            // En équipe, un tour peut contenir des dizaines de tirs (IA) : on accélère pour rester sous ~3 s
            const nbTirs = evenements.filter((ev) => ev.type === 'tir').length;
            const pause = Math.max(60, Math.min(450, 3000 / nbTirs));
            // Durée de vol d'un obus : long s'il y a peu de tirs, aucun obus s'il y en a trop
            const dureeObus = nbTirs <= 2 ? 0.8 : nbTirs <= 12 ? 0.3 : 0;

            // Le tir qui nous donne la victoire est filmé au ralenti
            const gagne = evenements.some((ev) => ev.type === 'fin' && ev.equipe_gagnante === monEquipe);
            const dernierTir = gagne && !CALME ? evenements.findLastIndex((ev) => ev.type === 'tir') : -1;

            let armeJouee = false; // l'arme spéciale vient d'être animée : ses tirs n'ont plus besoin d'obus
            for (const [i, ev] of evenements.entries()) {
                const monCamp = ev.equipe === monEquipe; // moi ou un coéquipier
                const grille = monCamp ? 'ennemie' : 'alliee'; // mon camp tire sur la grille ennemie
                if (ev.tireur) this.feu = ev.tireur === this.etat.moi.nom;
                const allie = monCamp && ev.tireur !== this.etat.moi.nom; // un coéquipier tire avec SES navires
                if (ev.type !== 'tir') armeJouee = false;

                if (ev.type === 'tour_passe') {
                    const qui = ev.tireur === this.etat.moi.nom ? "Tu n'as" : `${this.qui(ev)} n'a`;
                    this.noter(`${qui} pas joué à temps : tour passé.`, 'danger');
                } else if (ev.type === 'tir') {
                    if (!this.enLigne && !monCamp && equipePrecedente === monEquipe) await attendre(500); // l'IA "réfléchit"
                    if (dureeObus && !armeJouee) await this.regarder(grille); // sinon la caméra n'arrêterait pas de bouger
                    const final = i === dernierTir;
                    if (final) {
                        this.film = true;
                        this.panneau = null;
                    }
                    if (!armeJouee) await scene.tirerObus(grille, ev.x, ev.y, final ? 0.8 : dureeObus, { allie, final });
                    scene.animerImpact(grille, ev.x, ev.y, ev.resultat);
                    scene.ajouterMarqueur(grille, ev.x, ev.y, ev.resultat);
                    this.noter(this.texteTir(ev), ev.resultat === 'rate' ? 'rate' : monCamp ? 'succes' : 'danger', this.decrireCoup(ev));
                    if (final) {
                        scene.ralentir(0.2);
                        await attendre(1300);
                        scene.ralentir(1, 0.7);
                    }
                    if (ev.caisse) this.noter(this.texteCaisse(ev), 'or');
                    if (dureeObus) this.annoncerTir(ev, monCamp);
                    if (ev.resultat === 'coule' && ev.navire) {
                        scene.coulerNavire(grille, ev.navire, dureeObus > 0 || final);
                        if (dureeObus || final) await attendre(3400); // le temps de voir le navire sombrer
                    }
                    await attendre(armeJouee ? Math.min(pause, 130) : pause);
                } else if (ev.type === 'arme') {
                    this.noter(`${this.qui(ev)} : ${ev.navire} déclenche ${ev.nom} !`, 'arme');
                    // Les tirs de l'arme suivent juste après dans la liste
                    const suite = evenements.slice(i + 1);
                    const fin = suite.findIndex((e) => e.type !== 'tir');
                    const cases = (fin < 0 ? suite : suite.slice(0, fin)).map((e) => [e.x, e.y]);
                    if (dureeObus) {
                        await this.regarder(grille);
                        armeJouee = await scene.animerArme(grille, ev, cases, { allie });
                    }
                } else if (ev.type === 'serie') {
                    this.noter(`Série débloquée par ${this.qui(ev)} : ${ev.nom} — ${ev.description}`, 'serie');
                } else if (ev.type === 'tir_bonus') {
                    // restants = null : radar brouillé, le serveur ne dit pas combien
                    const restants = ev.restants === null ? '? (radar brouillé)' : `${ev.restants} restant(s)`;
                    this.noter(`Tir bonus pour ${this.qui(ev)} : ${restants}.`, 'info');
                } else if (ev.type === 'fin') {
                    const victoire = ev.equipe_gagnante === monEquipe;
                    this.fin = victoire ? 'victoire' : 'defaite';
                    sons.jouer(this.fin);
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

        /** Le résultat du tir en grand : c'est l'information la plus importante du tour. */
        annoncerTir(ev, monCamp) {
            const texte = {
                rate: 'Raté',
                touche: 'Touché !',
                coule: `${ev.navire?.nom ?? 'Navire'} coulé !`,
                caisse: 'Caisse !',
                brouille: 'Radar brouillé',
            }[ev.resultat];
            this.annoncer(texte, ev.resultat === 'rate' ? 'info' : ev.resultat === 'caisse' ? 'or' : monCamp ? 'succes' : 'danger');
        },

        texteTir(ev) {
            const qui = this.qui(ev);
            const verbe = qui === 'Toi' ? 'Tu tires' : `${qui} tire`;
            const resultat = {
                rate: "dans l'eau.",
                touche: 'TOUCHÉ !',
                coule: `COULÉ ! (${ev.navire?.nom ?? 'navire'})`,
                caisse: 'sur une caisse !',
                brouille: '??? (radar brouillé)',
            }[ev.resultat];
            return `${verbe} en ${this.coord(ev.x, ev.y)} : ${resultat}`;
        },

        texteCaisse(ev) {
            const qui = this.qui(ev);
            if (qui === 'Toi') return 'Caisse ramassée : pièces et XP gagnées !';
            return ev.equipe === this.etat.moi.equipe ? `${qui} ramasse une caisse de l'équipe.` : `${qui} a ramassé une de ses caisses.`;
        },

        /** coup : le tir raconté par cette ligne (voir decrireCoup), s'il y en a un. */
        noter(texte, genre, coup = null) {
            this.journal.unshift({ id: Date.now() + Math.random(), texte, genre, coup });
            this.journal = this.journal.slice(0, 200);
        },

        /** Met les deux grilles d'accord avec l'état envoyé par le serveur. */
        dessiner() {
            const { flotte, flotteAlliee, grilleAlliee, grilleEnnemie } = this.etat;
            const allies = (flotteAlliee ?? []).map((n) => ({ ...n, allie: true }));

            // Ma grille : ma flotte, celle de mes coéquipiers (en bleu) et les tirs adverses
            this.dessinerGrille('alliee', [...flotte, ...allies], grilleAlliee.tirs);

            // Grille ennemie : seulement les navires coulés, nos tirs...
            this.dessinerGrille('ennemie', grilleEnnemie.naviresCoules.map((n) => ({ ...n, coule: true })), grilleEnnemie.tirs);
            // ... les caisses de mon équipe et les cases révélées
            grilleEnnemie.caisses.filter((k) => !k.recuperee).forEach((k) => scene.ajouterCaisse('ennemie', k.x, k.y));
            grilleEnnemie.revelees
                .filter((r) => !this.dejaVisee(r.x, r.y))
                .forEach((r) => scene.ajouterMarqueur('ennemie', r.x, r.y, r.occupe ? 'revele_occupe' : 'revele_vide'));
        },

        dessinerGrille(grille, navires, tirs) {
            scene.majNavires(grille, navires);
            scene.effacerMarqueurs(grille);
            // Toutes les cases d'un navire coulé sont rose sombre, pas seulement celle du dernier tir
            const coulees = new Set(
                navires.filter((n) => n.coule).flatMap((n) => casesDuNavire(n.x, n.y, n.taille, n.orientation)).map(([x, y]) => `${x},${y}`),
            );
            tirs.forEach((t) => scene.ajouterMarqueur(grille, t.x, t.y, coulees.has(`${t.x},${t.y}`) ? 'coule' : t.resultat));
        },
    };
}
