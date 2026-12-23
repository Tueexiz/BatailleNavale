/**
 * Quel fichier pour quel navire ? Sert aux modèles 3D (public/modeles/*.glb)
 * et aux icônes de l'interface (public/modeles/icones/*.webp).
 * Ce fichier n'importe pas Three.js : l'interface peut l'utiliser sans charger la 3D.
 */

// Nom du navire (table types_bateaux) → nom du fichier
const FICHIERS = {
    'Porte-avions': 'porte-avions',
    Cuirassé: 'cuirasse',
    Croiseur: 'croiseur',
    'Sous-marin': 'sous-marin',
    Torpilleur: 'torpilleur',
};
// Bateau acheté à la boutique (table bateaux) → son modèle à lui
const BATEAUX = { Mistral: 'mistral', Tempête: 'tempete', Abysse: 'abysse', Colosse: 'colosse', Titan: 'titan' };
// Un navire inconnu (nouveau type ajouté en base) prend un modèle de la même taille
const PAR_TAILLE = { 2: 'torpilleur', 3: 'croiseur', 4: 'cuirasse', 5: 'porte-avions' };

export const fichierNavire = (navire) =>
    BATEAUX[navire.bateau] ?? FICHIERS[navire.nom] ?? PAR_TAILLE[navire.taille] ?? 'croiseur';

export const iconeNavire = (navire) => `/modeles/icones/${fichierNavire(navire)}.webp`;
