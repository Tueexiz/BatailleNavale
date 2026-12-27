/**
 * L'ouverture des pages en 3D (voir components/mise-a-leau.blade.php).
 * À étaler dans un composant Alpine : { ...chargement(), async init() { await this.charger(...) } }.
 *
 *   'affiche' : une image fixe de la première seconde du film. Construire la scène bloque la page
 *               jusqu'à 0,8 s : rien ne doit bouger pendant ce temps, sinon ça saccade.
 *   'film'    : tout est prêt, la cinématique part de cette même image (voir anime/Cinematique.js).
 *   'absent'  : le joueur a la main.
 */
const CALME = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
const attendre = (ms) => new Promise((r) => setTimeout(r, ms));
const FORCER = new URLSearchParams(location.search).get('cinematique'); // pour revoir le film : ?cinematique=1 (« combat » : voir scripts/affiches.js)

/** Un film n'est joué qu'une fois par partie : pas quand on recharge la page. */
function dejaVu(cle) {
    try {
        const vu = sessionStorage.getItem(cle);
        sessionStorage.setItem(cle, '1');
        return Boolean(vu);
    } catch {
        return false;
    }
}

export function chargement() {
    let scene3D = null;
    let ouverture = Promise.resolve(); // tenue quand le joueur a la main
    return {
        avancee: 0.05, // de 0 à 1
        etapeEnCours: 'On remplit la mer',
        voile: 'affiche',
        affiche: null, // adresse de l'image
        panne: false,

        /**
         * Charge Three.js puis appelle `creer(module3D)`, qui construit la scène et y pose ses objets.
         * Rend la main dès qu'elle existe ; le film et la suite s'enchaînent tout seuls.
         * @param {object} film  { style: 'mise-a-leau' ou 'combat', numero: la partie, jouer: faut-il un film ?, bateaux }
         */
        async charger(creer, { style, numero, jouer = true, bateaux = {} }) {
            const { ambianceDe } = await import('./anime/ciel');
            const nom = style === 'combat' || FORCER === 'combat' ? 'combat' : 'cale';
            this.affiche = `/images/affiches/${nom}-${ambianceDe(numero)}.webp`;
            const avecFilm = !CALME && (FORCER || (jouer && !dejaVu(`film-${style}-${numero}`)));
            document.documentElement.classList.add('en-cinema');
            try {
                const module3D = await import('./Scene3D');
                await document.fonts.load('600 56px Archivo').catch(() => {}); // police des lettres A, B, C…
                this.avancee = 0.35;
                this.etapeEnCours = 'On peint les coques';
                await attendre(30);
                const scene = (scene3D = creer(module3D));
                ouverture = this.lancerOuverture(scene, avecFilm ? { style: nom, bateaux } : null).catch((e) => this.finDuFilm(e));
                return scene;
            } catch (e) {
                this.panne = true;
                throw e;
            }
        },

        async lancerOuverture(scene, options) {
            const film = options && scene.preparerCinematique(options);
            this.avancee = 0.5;
            this.etapeEnCours = "L'équipage embarque";
            // Une panne de réseau ne doit pas bloquer la partie : 12 secondes au plus
            await Promise.race([Promise.all([scene.chargee((part) => (this.avancee = 0.5 + part * 0.45)), film?.pret]), attendre(12000)]);
            film?.chauffer();
            await scene.stable();
            this.avancee = 1;
            this.voile = 'film'; // l'affiche se fond dans la vraie image
            if (film) {
                const passer = (e) => e.key === 'Escape' && film.passer();
                window.addEventListener('keydown', passer);
                await attendre(250);
                await film.jouer();
                window.removeEventListener('keydown', passer);
            }
            this.finDuFilm();
        },
        /** Le film est fini (ou passé) : la grille est à l'écran. */
        filmFini() {
            return ouverture;
        },
        passerLeFilm() {
            scene3D?.cinematique?.passer();
        },
        finDuFilm(erreur = null) {
            if (erreur) console.error('Cinématique interrompue', erreur);
            if (erreur) scene3D?.abandonnerCinematique();
            document.documentElement.classList.remove('en-cinema');
            this.voile = 'absent';
        },
    };
}
