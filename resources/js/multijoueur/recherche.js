/**
 * Page « Duel en ligne ». Composant Alpine :
 *   x-data="recherche({ url: '/recherche', urlQuitter: '/recherche/quitter' })"
 *
 * Toutes les 3 s, POST /recherche : « je cherche toujours ». Le serveur répond avec le duel dès
 * qu'un autre joueur cherche aussi. Le pseudo de l'adversaire surgit de la mer, puis on part placer.
 */
import { installer } from '../interface/fondMer';
import { quandLaPageSeFerme, quandLeJoueurRevient } from '../presence';

const INTERVALLE = 3000;
const PROPOSER_IA = 45; // secondes d'attente avant de proposer l'IA
const PRESENTATION = 2200; // ms pour lire le nom de l'adversaire

export function recherche({ url, urlQuitter }) {
    let flotte = null;
    let minuteur = null;
    let enCours = false;
    let merPrete; // la mer 3D est chargée (ou indisponible)
    const mer = new Promise((fini) => (merPrete = fini));
    const debut = Date.now();

    return {
        secondes: 0,
        enLigne: null, // autres joueurs présents sur le site
        adversaire: null, // { pseudo, nom (du grade), image }
        depart: false,

        get mot() {
            return [this.adversaire ? this.adversaire.pseudo.toUpperCase() : 'DUEL'];
        },
        get titre() {
            if (this.adversaire) return `Ton adversaire : ${this.adversaire.pseudo}`;
            return this.attenteLongue ? "Personne pour l'instant" : 'On cherche ton adversaire';
        },
        get duree() {
            return `${Math.floor(this.secondes / 60)}:${String(this.secondes % 60).padStart(2, '0')}`;
        },
        get attenteLongue() {
            return this.secondes >= PROPOSER_IA;
        },
        get presents() {
            if (this.enLigne === 0) return 'Aucun autre joueur sur le site';
            return this.enLigne === 1 ? '1 autre joueur sur le site' : `${this.enLigne} autres joueurs sur le site`;
        },

        async init() {
            // Retour arrière du navigateur : on relance une recherche propre
            window.addEventListener('pageshow', (e) => e.persisted && window.location.reload());
            quandLaPageSeFerme(urlQuitter);
            quandLeJoueurRevient(() => this.demander());
            setInterval(() => (this.secondes = Math.floor((Date.now() - debut) / 1000)), 500);
            minuteur = setInterval(() => this.demander(), INTERVALLE);
            this.demander();

            flotte = await installer(this.$refs.scene, {
                mot: this.mot,
                vue: 'duel',
                hauteurMot: 5,
                decalage: () => ({ x: 0, y: window.innerWidth >= 1024 ? -0.08 : -0.12 }),
            });
            if (this.adversaire) flotte?.ecrire(this.mot); // trouvé pendant le chargement
            merPrete();
        },

        async demander() {
            if (enCours || this.adversaire || this.depart) return;
            enCours = true;
            try {
                const { data } = await window.axios.post(url);
                if (data.url) this.trouve(data);
                else this.enLigne = data.enLigne;
            } catch (e) {
                // réseau coupé : on réessaiera dans 3 s
            } finally {
                enCours = false;
            }
        },

        async trouve(data) {
            clearInterval(minuteur);
            if (!data.adversaire) {
                window.location = data.url;
                return;
            }
            this.adversaire = data.adversaire;
            document.title = `${this.adversaire.pseudo} t'attend !`; // visible si l'onglet est caché
            flotte?.ecrire(this.mot);
            flotte?.viser('ia');

            // Le nom surgit, on le lit, la caméra décolle. Le chrono de placement tourne : on n'attend pas la mer plus de 3 s
            const pause = (ms) => new Promise((fini) => setTimeout(fini, ms));
            await Promise.race([mer, pause(3000)]);
            await pause(PRESENTATION);
            this.depart = true;
            flotte?.ecrire([]);
            flotte?.viser('decollage', 1.6, 'power3.in');
            await pause(900);
            window.location = data.url;
        },
    };
}
