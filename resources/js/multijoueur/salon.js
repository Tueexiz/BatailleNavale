/**
 * Page du salon (maquette 06). Composant Alpine :
 *   x-data="salon({ etat: {...}, moiId: 3, urls: {...} })"
 *
 * Le temps réel passe par un canal de PRÉSENCE Reverb "salon.{id}" :
 *  - here / joining / leaving : qui a la page du salon ouverte (le point foncé) ;
 *  - SalonMisAJour : le nouvel état complet du salon (arrivée, départ, équipe, prêt…) ;
 *  - PartieLancee : l'hôte a lancé, tout le monde part vers le placement.
 *
 * Les boutons appellent le serveur en AJAX ; c'est lui qui décide et qui diffuse.
 * Toutes les 15 s, un heartbeat (POST presence) prouve que je suis encore là.
 */
import { quandLeJoueurRevient } from '../presence';

export function salon({ etat, moiId, urls, amis = [] }) {
    return {
        etat,
        volet: 'equipes', // téléphone : 'equipes' ou 'inviter'
        amis, // mes amis en ligne (rafraîchis par le heartbeat) : { id, pseudo, niveau, presence, dansLeSalon }
        invites: [], // ids des amis déjà invités depuis cette page
        moiId,
        connectes: [], // ids des joueurs qui ont la page ouverte
        occupe: false,
        erreur: null,
        copie: false,
        pseudoInvite: '',
        messageInvitation: '',
        invitationOk: false,

        get moi() {
            return this.etat.membres.find((m) => m.id === this.moiId);
        },
        get estHote() {
            return this.etat.hoteId === this.moiId;
        },

        init() {
            window.Echo.join(`salon.${this.etat.id}`)
                .here((joueurs) => (this.connectes = joueurs.map((j) => j.id)))
                .joining((joueur) => this.connectes.push(joueur.id))
                .leaving((joueur) => (this.connectes = this.connectes.filter((id) => id !== joueur.id)))
                .listen('SalonMisAJour', (e) => this.mettreAJour(e.salon))
                .listen('PartieLancee', (e) => (window.location = e.url));

            // Heartbeat du salon : je suis là. Au passage, le serveur retire les membres
            // muets depuis plus de 60 s (onglet fermé) et renvoie le nouvel état.
            const signeDeVie = async () => {
                try {
                    const { data } = await window.axios.post(urls.presence);
                    this.mettreAJour(data);
                    this.amis = data.amis ?? this.amis;
                } catch (e) {
                    // réseau coupé : on réessaiera
                }
            };
            setInterval(signeDeVie, urls.intervallePresence * 1000);
            // Retour sur l'onglet (les timers étaient ralentis) : heartbeat immédiat
            quandLeJoueurRevient(signeDeVie);
        },

        membresDe(equipe) {
            return this.etat.membres.filter((m) => m.equipe === equipe);
        },

        estConnecte(id) {
            return this.connectes.includes(id);
        },

        /** Remplace l'état ; si je n'y suis plus, c'est que l'hôte m'a expulsé. */
        mettreAJour(nouvelEtat) {
            if (!nouvelEtat.membres.some((m) => m.id === this.moiId)) {
                window.location = `${urls.index}?expulse=1`;
                return;
            }
            this.etat = nouvelEtat;
        },

        /** Envoie une action au serveur ; la réponse est le nouvel état du salon. */
        async action(url, donnees = {}) {
            this.occupe = true;
            this.erreur = null;
            try {
                const { data } = await window.axios.post(url, donnees);
                return data;
            } catch (e) {
                this.erreur = e.response?.data?.message ?? 'Erreur réseau, réessaie.';
                return null;
            } finally {
                this.occupe = false;
            }
        },

        async changerEquipe() {
            const etat = await this.action(urls.equipe);
            if (etat) this.mettreAJour(etat);
        },

        async basculerPret() {
            const etat = await this.action(urls.pret);
            if (etat) this.mettreAJour(etat);
        },

        async expulser(membre) {
            if (!confirm(`Expulser ${membre.pseudo} du salon ?`)) return;
            const etat = await this.action(`${urls.expulser}/${membre.id}`);
            if (etat) this.mettreAJour(etat);
        },

        async lancer(completerIa) {
            const reponse = await this.action(urls.lancer, { completer_ia: completerIa });
            if (reponse) window.location = reponse.url;
        },

        /** Invite un joueur par son pseudo (champ texte, ou bouton « Inviter » d'un ami). */
        async inviter(pseudo = this.pseudoInvite) {
            this.messageInvitation = '';
            try {
                const { data } = await window.axios.post(urls.inviter, { pseudo });
                this.invitationOk = true;
                this.messageInvitation = data.message;
                if (pseudo === this.pseudoInvite) this.pseudoInvite = '';
                return true;
            } catch (e) {
                this.invitationOk = false;
                this.messageInvitation = e.response?.data?.message ?? 'Erreur réseau, réessaie.';
                return false;
            }
        },

        async inviterAmi(ami) {
            if (await this.inviter(ami.pseudo)) this.invites.push(ami.id);
        },

        /** Texte du statut d'un ami. */
        statutAmi(ami) {
            if (ami.dansLeSalon || this.etat.membres.some((m) => m.id === ami.id)) return 'dans le salon';
            return { en_ligne: 'en ligne', en_salon: 'dans un salon', en_partie: 'en partie' }[ami.presence] ?? ami.presence;
        },

        async copierCode() {
            await navigator.clipboard?.writeText(this.etat.code);
            this.copie = true;
            setTimeout(() => (this.copie = false), 1500);
        },
    };
}
