/**
 * Règles de placement : du JavaScript "pur", sans aucune 3D.
 * On peut donc les tester et les expliquer indépendamment de l'affichage.
 * (Le serveur Laravel refera ces mêmes vérifications : on ne fait jamais
 * confiance au navigateur.)
 */

export const FLOTTE = [
    { nom: 'Porte-avions', taille: 5 },
    { nom: 'Cuirassé', taille: 4 },
    { nom: 'Croiseur', taille: 3 },
    { nom: 'Sous-marin', taille: 3 },
    { nom: 'Torpilleur', taille: 2 },
];

export const NB_CAISSES = 3;

/** Liste des cases [x, y] occupées par un bateau. */
export function casesDuNavire(x, y, taille, orientation) {
    const cases = [];
    for (let i = 0; i < taille; i++) {
        cases.push(orientation === 'H' ? [x + i, y] : [x, y + i]);
    }
    return cases;
}

/**
 * Peut-on poser ces cases ?
 *  - pas de dépassement de la grille
 *  - pas de superposition avec une case déjà occupée
 * @param {Set<string>} occupees  ensemble de "x,y" déjà pris
 */
export function placementValide(cases, tailleGrille, occupees) {
    return cases.every(([x, y]) =>
        x >= 0 && y >= 0 && x < tailleGrille && y < tailleGrille && !occupees.has(`${x},${y}`),
    );
}
