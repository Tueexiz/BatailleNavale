/**
 * Composants Alpine qui affichent la flotte en mer (jeu/FlotteEnMer.js) :
 *   fondMer : décor derrière une page (connexion, victoire, défaite)
 *   vitrine : boutique et règles, un chapitre à la fois
 *   accueil : menu principal, la caméra et le mot géant changent selon le choix survolé
 *
 * import() dynamique : Three.js n'est téléchargé que sur les pages qui en ont besoin.
 * Sans WebGL, ou pendant le chargement, on voit le bleu pastel du fond de page.
 */
import gsap from 'gsap';

export async function installer(conteneur, options) {
    try {
        const { FlotteEnMer } = await import('../jeu/FlotteEnMer');
        const flotte = new FlotteEnMer(conteneur, options);
        gsap.from(conteneur, { autoAlpha: 0, duration: 1.2, ease: 'power2.out' });
        return flotte;
    } catch (e) {
        console.warn('Décor 3D indisponible, on garde le fond uni.', e);
        return null;
    }
}

const grandEcran = () => window.innerWidth >= 1024;
const couche = () => window.innerWidth > window.innerHeight; // téléphone tenu couché

export function fondMer({ coulee = false, vue = 'accueil', mot = [], aDroite = false } = {}) {
    return {
        init() {
            installer(this.$refs.scene, {
                coulee,
                vue,
                mot,
                hauteurMot: vue === 'page' ? 4 : 6,
                decalage: () => {
                    if (grandEcran()) return { x: aDroite ? 0.17 : 0, y: 0 };
                    if (couche()) return { x: aDroite ? 0.25 : 0, y: 0 };
                    return { x: 0, y: { connexion: -0.33, page: -0.27, fin: -0.29 }[vue] ?? -0.12 }; // téléphone : le mot en haut, au-dessus des panneaux
                },
            });
        },
    };
}

/**
 * Boutique et règles : un menu de chapitres. Choisir un chapitre fait surgir son mot,
 * approche la caméra d'un navire et affiche son texte.
 *   chapitres : { cle: { mot: ['SONAR'], vue: 'accueil' } }
 * Le chapitre est noté dans l'adresse (#sonar) : on y revient après un achat ou un rechargement.
 */
export function vitrine({ chapitres }) {
    let flotte = null;
    const depuisAdresse = () => {
        const cle = decodeURIComponent(window.location.hash.slice(1));
        return chapitres[cle] ? cle : Object.keys(chapitres)[0];
    };

    return {
        chapitre: depuisAdresse(),

        async init() {
            const { mot, vue } = chapitres[this.chapitre];
            flotte = await installer(this.$refs.scene, { mot, vue, hauteurMot: 4, decalage: () => ({ x: 0, y: grandEcran() ? -0.17 : -0.24 }) });
            this.montrer(); // un autre chapitre a pu être choisi pendant le chargement
            window.addEventListener('hashchange', () => this.choisir(depuisAdresse()));
        },
        choisir(cle) {
            if (cle === this.chapitre) return;
            this.chapitre = cle;
            history.replaceState(null, '', `#${cle}`);
            this.$refs.textes.scrollTop = 0;
            this.montrer();
        },
        montrer() {
            const { mot, vue, bateau } = chapitres[this.chapitre];
            flotte?.habiller(vue, bateau);
            if (flotte && flotte.mot !== mot) flotte.ecrire(mot);
            flotte?.viser(vue);
            // Téléphone : le menu défile pour garder le chapitre choisi à l'écran
            this.$nextTick(() => this.$root.querySelector('.vitrine-menu .actif')?.scrollIntoView({ inline: 'center', block: 'nearest', behavior: 'smooth' }));
        },
    };
}

// Pour chaque choix du menu : le mot qui surgit de l'eau
const MOTS = { accueil: ['BATAILLE', 'NAVALE'], reprise: ['REPRENDRE'], ia: ['CONTRE', "L'IA"], duel: ['DUEL'], equipe: ['ÉQUIPE'] };
const VUES = { accueil: 'accueil', reprise: 'accueil', ia: 'ia', duel: 'duel', equipe: 'equipe' };
const DESCRIPTIONS = {
    accueil: 'Choisis ta bataille',
    reprise: "Ta flotte t'attend là où tu l'as laissée",
    ia: 'Tout de suite, à ton rythme, sans chrono',
    duel: 'On te trouve un adversaire, la victoire compte au classement',
    equipe: 'Avec tes amis, de 1 contre 1 à 16 contre 16',
};

export function accueil() {
    let flotte = null; // hors de l'état Alpine : il rendrait réactifs tous les objets Three.js
    let attente = null;

    return {
        mode: null, // choix en cours : reprise, ia, duel, equipe (null = aucun)
        depart: false, // une partie est en train de se lancer

        async init() {
            flotte = await installer(this.$refs.scene, { mot: MOTS.accueil });
            // Retour arrière du navigateur : il peut remettre la page telle qu'on l'a quittée
            window.addEventListener('pageshow', (e) => e.persisted && window.location.reload());
        },

        get description() {
            return DESCRIPTIONS[this.mode ?? 'accueil'];
        },
        /** Attributs d'un bouton du menu (x-bind) : le survoler ou y aller au clavier le choisit. */
        choix(mode) {
            return {
                '@pointerenter': (e) => e.pointerType === 'mouse' && this.choisir(mode),
                '@focus': (e) => e.target.matches(':focus-visible') && this.choisir(mode),
                '@click.prevent': (e) => this.cliquer(mode, e.pointerType === 'touch'),
                ':class': () => this.mode === mode && 'actif',
            };
        },

        /** Petit délai : survoler le menu en vitesse ne secoue pas la mer. */
        bientot(action) {
            clearTimeout(attente);
            attente = setTimeout(() => !this.depart && action(), 110);
        },
        /** Survol ou clavier sur un mode de jeu. */
        choisir(mode) {
            this.bientot(() => {
                if (mode === this.mode) return;
                this.mode = mode;
                flotte?.ecrire(MOTS[mode]);
                flotte?.viser(VUES[mode]);
            });
        },
        /** Survol d'un lien du haut : son nom surgit. null : on revient au choix en cours. */
        montrerPage(mot) {
            this.bientot(() => {
                flotte?.ecrire(mot ? [mot] : MOTS[this.mode ?? 'accueil']);
                flotte?.viser(mot ? 'accueil' : VUES[this.mode ?? 'accueil']);
            });
        },
        /** Clic sur un mode : on le lance. Au doigt, pas de survol : le premier appui le choisit, le second le lance. */
        cliquer(mode, auDoigt) {
            if (auDoigt && this.mode !== mode) this.choisir(mode);
            else this.lancer(mode);
        },
        /** Les lettres coulent, la caméra décolle, puis on change de page. */
        lancer(mode) {
            if (this.depart) return;
            this.depart = true;
            clearTimeout(attente);
            flotte?.ecrire([]);
            flotte?.viser('decollage', 1.6, 'power3.in');
            const calme = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            setTimeout(() => {
                const choix = this.$root.querySelector(`[data-mode=${mode}]`);
                if (choix.form) choix.form.submit();
                else window.location = choix.href;
            }, flotte && !calme ? 900 : 0);
        },
    };
}
