/** Quel temps fait-il dans cette partie ? Fichier à part, sans Three.js : l'écran de chargement s'en sert tout de suite. */

/** Pour essayer, et pour scripts/affiches.js : ?meteo=jour, couchant ou tempete. */
const CHOISIE = ['jour', 'couchant', 'tempete'].find((nom) => nom === new URLSearchParams(location.search).get('meteo'));

/**
 * Le temps est tiré au hasard : 1 fois sur 2 plein jour, sinon coucher de soleil ou tempête.
 * Le tirage part du numéro de la partie, mélangé : impossible à deviner, mais tous ses joueurs
 * voient le même ciel, et il ne change pas si on recharge la page.
 */
export function ambianceDe(numero) {
    if (CHOISIE) return CHOISIE;
    let h = Math.imul(numero ^ 0x9e3779b9, 0x85ebca6b);
    h = Math.imul(h ^ (h >>> 13), 0xc2b2ae35);
    const de = ((h ^ (h >>> 16)) >>> 0) / 2 ** 32; // de 0 à 1
    return de < 0.5 ? 'jour' : de < 0.76 ? 'couchant' : 'tempete';
}
