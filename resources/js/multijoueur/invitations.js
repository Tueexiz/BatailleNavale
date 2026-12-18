/**
 * Encart des invitations reçues (sur toutes les pages). Composant Alpine :
 *   x-data="invitations(3)"   (3 = mon id)
 *
 * On écoute MON canal privé "App.Models.User.{id}" : seul moi peux m'y abonner
 * (vérifié par routes/channels.php). Le serveur y envoie InvitationSalon.
 */
export function invitations(moiId) {
    return {
        liste: [],

        init() {
            window.Echo.private(`App.Models.User.${moiId}`).listen('InvitationSalon', (e) => {
                this.liste.push({ id: Date.now(), ...e });
            });
        },

        ignorer(invitation) {
            this.liste = this.liste.filter((i) => i !== invitation);
        },
    };
}
