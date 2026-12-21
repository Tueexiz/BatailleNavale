/**
 * Règles de placement : du JavaScript "pur", sans aucune 3D.
 * On peut donc les tester et les expliquer indépendamment de l'affichage.
 * (Le serveur Laravel refera ces mêmes vérifications : on ne fait jamais
 * confiance au navigateur : voir app/Jeu/Placement.php.)
 * La liste des navires vient du serveur (table types_bateaux).
 */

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

/**
 * Le joueur tient un navire par sa case n° `prise` et vise la case c :
 * où commence le navire ? On le garde toujours entier dans la grille.
 */
export function debutDuNavire(c, taille, orientation, prise, tailleGrille) {
    const borner = (v) => Math.min(Math.max(v, 0), tailleGrille - taille);
    return orientation === 'H' ? { x: borner(c.x - prise), y: c.y } : { x: c.x, y: borner(c.y - prise) };
}

/**
 * Tourner un navire posé, en gardant la case c sous lui. On essaie d'abord de pivoter
 * autour de c, puis de décaler le navire. null = aucune place.
 */
export function pivoter(navire, c, tailleGrille, occupees) {
    const orientation = navire.orientation === 'H' ? 'V' : 'H';
    const prise = Math.abs(c.x - navire.x) + Math.abs(c.y - navire.y);
    const essais = [...Array(navire.taille).keys()].sort((a, b) => Math.abs(a - prise) - Math.abs(b - prise));
    for (const essai of essais) {
        const debut = debutDuNavire(c, navire.taille, orientation, essai, tailleGrille);
        if (placementValide(casesDuNavire(debut.x, debut.y, navire.taille, orientation), tailleGrille, occupees)) {
            return { ...debut, orientation };
        }
    }
    return null;
}
