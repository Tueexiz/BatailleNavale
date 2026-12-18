/**
 * Écran d'attente après MON placement (partie en ligne). Composant Alpine :
 *   x-data="attente({ etat: {...}, urlEtat: '/parties/1/etat', urlPartie: '/parties/1' })"
 *
 * On écoute le canal privé "partie.{id}" :
 *  - PlacementValide : un autre joueur a validé → on recharge la liste ;
 *  - PartieDemarree  : tout le monde a validé → direction la bataille.
 * Aucun rechargement de page : l'écran se débloque tout seul.
 * Le chrono de placement est affiché ici aussi : à 0, n'importe quel joueur prévient le serveur.
 */
import { chronoPlacement } from './chronoPlacement';

export function attente({ etat, urlEtat, urlPartie, chrono = null }) {
    return {
        etat,
        // Chrono de placement : à 0, le serveur place les retardataires au hasard
        ...chronoPlacement(chrono),

        get nbValides() {
            return this.etat.participants.filter((p) => p.placementValide).length;
        },

        init() {
            window.Echo.private(`partie.${this.etat.partie.id}`)
                // Une fois abonné, on recharge : un joueur a pu valider pendant le chargement de la page
                .subscribed(() => this.recharger())
                .listen('PlacementValide', () => this.recharger())
                .listen('PartieDemarree', (e) => (window.location = e.url))
                .listen('PartieTerminee', (e) => (window.location = e.url));
            this.demarrerChronoPlacement();
        },

        async recharger() {
            const { data } = await window.axios.get(urlEtat);
            this.etat = data;
            if (data.partie.statut !== 'placement') window.location = urlPartie;
        },
    };
}
