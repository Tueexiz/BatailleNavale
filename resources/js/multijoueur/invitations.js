/**
 * Encart des invitations reçues (sur toutes les pages). Composant Alpine :
 *   x-data="invitations(3)"   (3 = mon id)
 *
 * On écoute MON canal privé "App.Models.User.{id}" : seul moi peux m'y abonner
 * (vérifié par routes/channels.php). Le serveur y envoie InvitationSalon.
 *
 * Ce composant est sur TOUTES les pages : il envoie aussi le « signe de vie » du joueur
 * (POST /presence toutes les 15 s). Grâce à lui, ses amis le voient « en ligne », et
 * s'il ferme l'onglet, il est retiré de son salon (départ signalé à la fermeture, cf. presence.js).
 */
import { quandLaPageSeFerme, quandLeJoueurRevient } from '../presence';

export function invitations(moiId, urlPresence, intervallePresence = 15) {
    return {
        liste: [],
        duel: null, // { de, grade } : un joueur présent sur le site cherche un adversaire

        init() {
            let effacer = null;
            window.Echo.private(`App.Models.User.${moiId}`)
                .listen('InvitationSalon', (e) => this.liste.push({ id: Date.now(), ...e }))
                .listen('RechercheLancee', (e) => {
                    if (window.location.pathname === '/recherche') return; // je cherche déjà : on va se trouver
                    this.duel = e;
                    clearTimeout(effacer);
                    effacer = setTimeout(() => (this.duel = null), 30000);
                });

            const signeDeVie = () => window.axios.post(urlPresence).catch(() => {});
            signeDeVie(); // tout de suite : efface un éventuel « départ » envoyé par la page précédente
            setInterval(signeDeVie, intervallePresence * 1000);
            // Onglet en arrière-plan (timers ralentis) puis de retour : heartbeat immédiat
            quandLeJoueurRevient(signeDeVie);
            // Fermeture de l'onglet : départ propre (cf. resources/js/presence.js)
            quandLaPageSeFerme(urlPresence);
        },

        ignorer(invitation) {
            this.liste = this.liste.filter((i) => i !== invitation);
        },
    };
}
