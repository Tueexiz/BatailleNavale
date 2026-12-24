/**
 * Où la grille peut-elle s'afficher ? Entre le bandeau du haut (x-ref="haut") et les commandes (x-ref="bas"),
 * mesurés à l'écran : le cadrage suit leur vraie taille, sur tous les téléphones.
 * Téléphone couché : les deux sont sur les côtés, la grille va entre eux.
 */
export const GRAND_ECRAN = 1280; // au-delà, les panneaux flottent de chaque côté (xl: en CSS)

export function placeLibre({ haut, bas }) {
    const h = haut.getBoundingClientRect();
    const b = bas.getBoundingClientRect();
    if (b.left > h.right) return { haut: 44, bas: 10, gauche: h.right + 8, droite: window.innerWidth - b.left + 8 };
    return { haut: h.bottom + 10, bas: window.innerHeight - b.top + 10, gauche: 8, droite: 8 };
}
