"""
Caisse bonus flottante (1 case). Lancer depuis la racine du projet :
  blender --background --factory-startup --python scripts/blender/caisse.py
"""
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from outils import Piece, demarrer, finir, materiau  # noqa: E402

M, racine = demarrer('Caisse')
M['or'] = materiau('or', (0.85, 0.50, 0.08), 0.9, 0.3)
M['bois'] = materiau('bois', (0.62, 0.34, 0.12), 0.0, 0.75)
c = Piece('Coque', M)
D = 2.3  # demi-côté
c.boite((0, 0, 1.0), (2 * D - 0.1, 2 * D - 0.1, 3.5), 'bois', biseau=0.08)
for i in range(-2, 3):  # joints entre les planches
    for s in (1, -1):
        c.boite((i * 0.75, s * (D - 0.04), 1.0), (0.07, 0.04, 3.3), 'noir')
        c.boite((s * (D - 0.04), i * 0.75, 1.0), (0.04, 0.07, 3.3), 'noir')
for x in (1, -1):
    for y in (1, -1):  # montants d'angle
        c.boite((x * D, y * D, 1.0), (0.6, 0.6, 3.6), 'or', biseau=0.08)
    for z in (-0.7, 2.75):  # cerclages
        c.boite((x * D, 0, z), (0.45, 2 * D, 0.5), 'or', biseau=0.06)
        c.boite((0, x * D, z), (2 * D, 0.45, 0.5), 'or', biseau=0.06)
c.boite((0, 0, 2.82), (2 * D, 0.7, 0.14), 'or', biseau=0.04)
c.boite((0, 0, 2.84), (0.7, 2 * D, 0.14), 'or', biseau=0.04)
finir('caisse', racine, [c.terminer(racine)])
