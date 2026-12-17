/**
 * Encart des invitations reçues (sur toutes les pages). Composant Alpine :
 *   x-data="invitations(3)"   (3 = mon id)
 *
 * On écoute MON canal privé "App.Models.User.{id}" : seul moi peux m'y abonner
 * (vérifié par routes/channels.php). Le serveur y envoie InvitationSalon.
 *
 * Ce composant est sur TOUTES les pages : il envoie aussi le « signe de vie » du joueur
 * (POST /presence toutes les 15 s). Grâce à lui, ses amis le voient « en ligne », et
 * s'il ferme l'onglet, il est retiré de son salon au bout de 60 s.
 */
export function invitations(moiId, urlPresence, intervallePresence = 15) {
    return {
        liste: [],

        init() {
            window.Echo.private(`App.Models.User.${moiId}`).listen('InvitationSalon', (e) => {
                this.liste.push({ id: Date.now(), ...e });
            });

            setInterval(() => window.axios.post(urlPresence).catch(() => {}), intervallePresence * 1000);
        },

        ignorer(invitation) {
            this.liste = this.liste.filter((i) => i !== invitation);
        },
    };
}
