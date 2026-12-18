/**
 * Outils de PRÉSENCE communs (heartbeat) : mise en veille du navigateur et départ propre.
 *
 * LE PROBLÈME : quand un onglet passe en arrière-plan, le navigateur RALENTIT ses timers
 * (setInterval au plus 1 fois par seconde, puis 1 fois par minute au bout de 5 min dans Chrome).
 * Notre heartbeat de 15 s peut donc arriver trop tard : le serveur croirait le joueur parti.
 *
 * CE QU'ON FAIT :
 *  1. dès que l'onglet redevient visible (visibilitychange) ou reprend le focus,
 *     on envoie un heartbeat TOUT DE SUITE, sans attendre le prochain tic ;
 *  2. à la fermeture de la page (pagehide), on prévient le serveur avec
 *     fetch(..., { keepalive: true }) : la requête part même si la page se ferme.
 *     Le serveur « antidate » alors le dernier signe de vie : sans nouveau heartbeat
 *     dans les 10 s (le temps d'un rechargement de page), le joueur est compté parti.
 *
 * CE QUI RESTE (limite connue) : un onglet caché depuis longtemps n'envoie qu'un
 * heartbeat par minute ; le délai de 60 s du serveur peut alors être dépassé de peu.
 * Le retour sur l'onglet corrige tout de suite la situation (point 1).
 */

/** Appelle « callback » quand le joueur revient sur la page (onglet visible, focus, retour arrière). */
export function quandLeJoueurRevient(callback) {
    let dernierAppel = 0;
    const revenir = () => {
        // visibilitychange et focus arrivent souvent ensemble : un seul appel par seconde
        if (document.visibilityState !== 'visible' || Date.now() - dernierAppel < 1000) return;
        dernierAppel = Date.now();
        callback();
    };
    document.addEventListener('visibilitychange', revenir);
    window.addEventListener('focus', revenir);
    // Page restaurée depuis le cache du navigateur (bouton « retour ») : elle n'a pas été rechargée
    window.addEventListener('pageshow', (e) => e.persisted && revenir());
}

/** À la fermeture de la page, envoie POST url { depart: true } sans bloquer la fermeture. */
export function quandLaPageSeFerme(url) {
    window.addEventListener('pagehide', () => {
        // keepalive : le navigateur termine la requête même après la fermeture de l'onglet
        // (axios ne sait pas le faire, d'où fetch). Le jeton CSRF est dans la balise <meta>.
        fetch(url, {
            method: 'POST',
            keepalive: true,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            body: JSON.stringify({ depart: true }),
        }).catch(() => {});
    });
}
