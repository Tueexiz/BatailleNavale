/**
 * Garder l'image fluide, surtout sur téléphone. Partagé par le jeu (Scene3D) et le décor des pages (FlotteEnMer).
 *   - au doigt : ombres calculées une image sur deux, en plus petit, et 60 images par seconde au plus
 *     (un écran à 120 Hz ferait chauffer le téléphone pour rien) ;
 *   - si ça rame quand même, la qualité baisse d'un cran à la fois ;
 *   - en quittant la page, la mémoire de la carte graphique est rendue tout de suite.
 */
export const TELEPHONE = window.matchMedia('(pointer: coarse)').matches;

const TROP_LENT = 1 / 32; // secondes par image

export class Fluidite {
    /**
     * @param {THREE.WebGLRenderer} renderer
     * @param {THREE.DirectionalLight} soleil
     * @param {function} surChangement  appelée quand la résolution change
     */
    constructor(renderer, soleil, surChangement) {
        Object.assign(this, { renderer, soleil, surChangement, niveau: 0, images: 0, duree: 0, avant: -Infinity, paire: false });
        renderer.setPixelRatio(Math.min(window.devicePixelRatio, 1.5));
        soleil.shadow.mapSize.setScalar(TELEPHONE ? 1024 : 2048);
        if (TELEPHONE) renderer.shadowMap.autoUpdate = false;
        this.debut = performance.now();
        this.#rendreLaMemoire();
    }

    /**
     * Safari garde la 3D des pages quittées : environ 100 Mo de plus à chaque écran, jusqu'à ce que
     * l'iPhone ferme l'onglet. On la libère donc en partant. Si le bouton Retour ressort la page telle
     * quelle, elle n'a plus d'image : on la recharge.
     */
    #rendreLaMemoire() {
        window.addEventListener('pagehide', () => {
            this.partie = true;
            this.renderer.setAnimationLoop(null);
            this.renderer.dispose();
            this.renderer.forceContextLoss();
        });
        window.addEventListener('pageshow', (e) => e.persisted && window.location.reload());
    }

    /** Faut-il dessiner cette image ? temps : l'heure donnée par le navigateur, en ms. */
    aDessiner(temps) {
        if (!TELEPHONE) return true;
        if (temps - this.avant < 10) return false; // écran à 120 Hz : une image sur deux
        this.avant = temps;
        this.paire = !this.paire;
        if (this.paire) this.renderer.shadowMap.needsUpdate = true;
        return true;
    }

    /** Après chaque image. Les premières secondes ne comptent pas : c'est le chargement qui rame, pas le jeu. */
    mesurer(delta) {
        if (performance.now() - this.debut < 4000) return;
        this.images++;
        this.duree += delta;
        if (this.images < 60) return;
        if (this.duree / this.images > TROP_LENT && this.niveau < 3 && document.visibilityState === 'visible') {
            this.niveau++;
            if (this.niveau === 1) this.renderer.setPixelRatio(1);
            if (this.niveau === 2) this.soleil.castShadow = false;
            if (this.niveau === 3) this.renderer.setPixelRatio(0.7);
            this.surChangement();
        }
        this.images = this.duree = 0;
    }
}
