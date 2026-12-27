/**
 * Les sons de la bataille (public/sons, fabriqués avec earshot). Un seul lecteur pour toute la page.
 *
 * Un navigateur interdit le son tant que le joueur n'a rien touché : le lecteur se réveille
 * au premier clic ou à la première touche. Tant que `demarrer` n'est pas appelé, il se tait.
 */
const NOMS = ['canon', 'canon-loin', 'plouf', 'explosion', 'coule', 'caisse', 'sonar', 'avion', 'torpille', 'fusee', 'tonnerre', 'cloche', 'victoire', 'defaite'];
const BOUCLES = { mer: 20, vent: 20, pluie: 12 }; // durée exacte de la boucle, en secondes
const FORCES = { canon: 0.9, 'canon-loin': 0.4, plouf: 0.45, explosion: 0.75, coule: 0.85, caisse: 0.5, sonar: 0.35, avion: 0.4, torpille: 0.5, fusee: 0.35, tonnerre: 0.4, cloche: 0.35, victoire: 0.6, defaite: 0.55 };
const CLE = 'son';

class Sons {
    coupe = localStorage.getItem(CLE) === '0';
    pistes = new Map(); // nom → son décodé
    enCours = new Set();
    derniers = new Map(); // nom → heure du dernier départ
    vitesse = 1; // < 1 pendant le ralenti
    camera = null; // l'oreille : d'où l'on écoute (Scene3D)

    /** @param {string[]} boucles  bruits de fond : mer, vent, pluie */
    async demarrer(boucles = ['mer']) {
        this.boucles = boucles;
        if (this.contexte) return this.#lancerBoucles();
        this.contexte = new AudioContext();
        this.sortie = this.contexte.createGain();
        this.sortie.gain.value = this.coupe ? 0 : 1;
        this.sortie.connect(this.contexte.destination);
        // Sur iPhone, l'état devient « interrupted » après un appel ou un verrouillage
        const reveiller = () => this.contexte.state !== 'running' && !document.hidden && this.contexte.resume();
        ['pointerdown', 'keydown'].forEach((nom) => window.addEventListener(nom, reveiller));
        document.addEventListener('visibilitychange', () => (document.hidden ? this.contexte.suspend() : reveiller()));
        await Promise.all([...NOMS, ...Object.keys(BOUCLES)].map((nom) => this.#charger(nom)));
        this.#lancerBoucles();
    }

    async #charger(nom) {
        try {
            const reponse = await fetch(`/sons/${nom}.mp3`);
            this.pistes.set(nom, await this.contexte.decodeAudioData(await reponse.arrayBuffer()));
        } catch (e) {
            console.warn(`Son ${nom} indisponible`, e);
        }
    }

    #lancerBoucles() {
        this.fond?.forEach((source) => source.stop());
        this.fond = this.boucles.filter((nom) => this.pistes.has(nom)).map((nom) => {
            // On boucle à l'intérieur du fichier : le silence que le mp3 ajoute au bord n'est jamais joué
            const source = new AudioBufferSourceNode(this.contexte, { buffer: this.pistes.get(nom), loop: true, loopStart: 0.2, loopEnd: 0.2 + BOUCLES[nom] });
            const volume = this.contexte.createGain();
            volume.gain.setValueAtTime(0, this.contexte.currentTime);
            volume.gain.linearRampToValueAtTime(nom === 'mer' ? 0.8 : 1.4, this.contexte.currentTime + 2.5);
            source.connect(volume).connect(this.sortie);
            source.start();
            return source;
        });
    }

    /** @param {{force?: number, lieu?: THREE.Vector3}} options  lieu : point du monde d'où vient le son */
    jouer(nom, { force = 1, lieu = null } = {}) {
        const piste = this.pistes.get(nom);
        if (!piste || this.coupe || this.contexte.state !== 'running') return;
        const maintenant = this.contexte.currentTime;
        // Vingt obus à la fois (grandes parties) : on n'en entend que quelques-uns
        if (maintenant - (this.derniers.get(nom) ?? -1) < 0.07 || this.enCours.size > 14) return;
        this.derniers.set(nom, maintenant);

        const hauteur = ['victoire', 'defaite', 'cloche'].includes(nom) ? 1 : 0.92 + Math.random() * 0.16; // jamais deux fois le même son
        const source = new AudioBufferSourceNode(this.contexte, { buffer: piste, playbackRate: hauteur * this.vitesse });
        source.hauteur = hauteur;
        const volume = new GainNode(this.contexte, { gain: FORCES[nom] * force });
        source.connect(volume).connect(new StereoPannerNode(this.contexte, { pan: this.#cote(lieu) })).connect(this.sortie);
        this.enCours.add(source);
        source.onended = () => this.enCours.delete(source);
        source.start();
    }

    /** Gauche ou droite ? D'après la place du bruit à l'écran. */
    #cote(lieu) {
        if (!lieu || !this.camera) return 0;
        return Math.max(-1, Math.min(1, lieu.clone().project(this.camera).x)) * 0.6;
    }

    ralentir(vitesse) {
        this.vitesse = vitesse;
        this.enCours.forEach((s) => s.playbackRate.setTargetAtTime(s.hauteur * vitesse, this.contexte.currentTime, 0.08));
    }

    couper(oui) {
        this.coupe = oui;
        localStorage.setItem(CLE, oui ? '0' : '1');
        this.sortie?.gain.setTargetAtTime(oui ? 0 : 1, this.contexte.currentTime, 0.05);
    }
}

export const sons = new Sons();
