/**
 * Chrono de PLACEMENT (parties en ligne), partagé par la page de placement et la page d'attente.
 *
 * Même principe que le chrono de tour (partie.js) :
 *  - le serveur envoie l'échéance (fin) et SON heure (maintenant), en millisecondes ;
 *  - on calcule le décalage avec l'horloge du navigateur, puis le compte à rebours ;
 *  - à 0, on prévient le serveur (POST placement-expire). C'est LUI qui vérifie l'heure,
 *    place au hasard les flottes manquantes et démarre la partie (événement PartieDemarree).
 *
 * Utilisation dans un composant Alpine : ...chronoPlacement(chrono), puis this.demarrerChronoPlacement() dans init().
 * (Des méthodes et pas des « get » : l'opérateur ... recopierait la valeur d'un getter au lieu du getter.)
 */
export function chronoPlacement(chrono) {
    let dernierAppel = 0; // on ne rappelle pas le serveur plus d'une fois toutes les 3 s

    return {
        chrono, // null = pas de chrono (partie contre l'IA)
        maintenantPlacement: Date.now(),
        decalagePlacement: chrono ? chrono.maintenant - Date.now() : 0,

        demarrerChronoPlacement() {
            if (!this.chrono) return;
            setInterval(() => {
                this.maintenantPlacement = Date.now();
                if (this.secondesPlacement() === 0 && Date.now() - dernierAppel > 3000) {
                    dernierAppel = Date.now();
                    this.signalerPlacementExpire();
                }
            }, 250);
        },

        /** Secondes restantes, d'après l'heure du SERVEUR (null = pas de chrono). */
        secondesPlacement() {
            if (!this.chrono) return null;
            return Math.max(0, Math.ceil((this.chrono.fin - (this.maintenantPlacement + this.decalagePlacement)) / 1000));
        },

        /** Largeur de la barre (100 % = temps complet). */
        pourcentagePlacement() {
            return this.chrono ? Math.min(100, (this.secondesPlacement() / this.chrono.duree) * 100) : 0;
        },

        /** « 1:05 » */
        texteChronoPlacement() {
            const s = this.secondesPlacement() ?? 0;
            return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`;
        },

        async signalerPlacementExpire() {
            try {
                const { data } = await window.axios.post(this.chrono.url);
                window.location = data.redirection;
            } catch (e) {
                // 422 : trop tôt pour le serveur, ou un autre joueur a été plus rapide (PartieDemarree arrive)
            }
        },
    };
}
