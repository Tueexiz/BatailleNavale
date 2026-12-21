"""
Croiseur (3 cases). Lancer depuis la racine du projet :
  blender --background --factory-startup --python scripts/blender/croiseur.py
"""
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from outils import (Coque, Piece, affut, ancre, avion, canot, cheminee, demarrer, echelle, fenetres, finir,  # noqa: E402
                    hublots, manche_a_air, radar, radeau, rambarde, symetrique, tourelle)

M, racine = demarrer('Croiseur')
P = 1.25
c = Piece('Coque', M)
coque = Coque(27.6, 3.9, P, -0.95, elan=1.25, tonture=0.95)
coque.construire(c)
coque.garde_corps(c, -13.1, 13.0, 0.5)
ancre(c, coque, 10.8, 1.3)
zp = coque.z_pont

for cote in (1, -1):
    for i in range(34):
        x = -10 + i * 0.58
        y = cote * coque.bord(x, 0.82)
        c.tube((x, y * 0.97, 0.82), (x, y + cote * 0.012, 0.82), 0.03, 'noir', cotes=6)
    for x in (-12, 9.4, 11.2):
        y = cote * (coque.demi_pont(x) - 0.25)
        for d in (0, 0.25):
            c.tube((x + d, y, zp(x)), (x + d, y, zp(x) + 0.17), 0.06, 'canon', cotes=8)
    for i in range(10):
        x = 9.6 + i * 0.22
        c.boite((x, cote * 0.24, zp(x) + 0.05), (0.18, 0.08 if i % 2 else 0.035, 0.045), 'noir')
    c.tube((9.4, cote * 0.24, zp(9.4)), (9.4, cote * 0.24, zp(9.4) + 0.24), 0.14, 'canon', cotes=12)

# Superstructure : socle, château avant, château arrière
c.prisme(symetrique([(4.6, 0.6), (4.0, 1.25), (-4.2, 1.3), (-5.2, 0.8)]), P - 0.08, P + 0.85, 'gris', dessus='sol')
c.prisme(symetrique([(4.0, 0.5), (3.6, 0.95), (1.0, 0.95)]), P + 0.85, P + 1.65, 'gris', dessus='sol')
c.prisme(symetrique([(3.75, 0.5), (3.4, 0.9), (1.6, 0.85)]), P + 1.65, P + 2.35, 'gris', dessus='sol')
c.prisme(symetrique([(3.7, 0.7), (3.3, 1.45), (2.6, 1.45)]), P + 1.6, P + 1.68, 'sol', biseau=0)
fenetres(c, 3.75, 0, P + 2.06, 0.92, 6, h=0.18)
c.prisme(symetrique([(3.0, 0.4), (2.7, 0.55), (1.9, 0.5)]), P + 2.35, P + 3.3, 'gris', haut=(0.85, 0.85), dessus='sol')
c.tube((2.45, 0, P + 3.3), (2.45, 0, P + 3.6), 0.34, 'gris', cotes=14, dessus='sol')
c.boite((2.5, 0, P + 3.72), (0.34, 0.42, 0.26), 'gris', biseau=0.04)
c.boite((2.52, 0, P + 3.74), (0.14, 1.3, 0.13), 'gris', biseau=0.025)
c.prisme(symetrique([(-3.0, 0.6), (-4.4, 0.55)]), P + 0.85, P + 1.7, 'gris', haut=(0.92, 0.9), dessus='sol')
c.tube((-3.8, 0, P + 1.7), (-3.8, 0, P + 2.05), 0.28, 'gris', cotes=12)
c.boite((-3.8, 0, P + 2.15), (0.14, 1.05, 0.13), 'gris', biseau=0.025)

for cote in (1, -1):
    hublots(c, -3.8, 3.4, cote * 1.285, P + 0.5, 0.55)
    hublots(c, 1.3, 3.3, cote * 0.95, P + 1.28, 0.45)
    for i in range(5):
        c.boite((3.15 - i * 0.29, cote * (0.895 - i * 0.008), P + 2.06), (0.21, 0.03, 0.18), 'vitre')
    rambarde(c, [(4.0, cote * 1.2), (-4.2, cote * 1.25), (-5.1, cote * 0.78)], P + 0.85)
    rambarde(c, [(3.3, cote * 0.85), (1.6, cote * 0.8)], P + 2.35)
    c.boite((2.95, cote * 1.43, P + 1.8), (0.65, 0.03, 0.24), 'gris')
    c.tube((2.85, cote * 1.2, P + 1.68), (2.85, cote * 1.2, P + 1.92), 0.04, 'canon', cotes=6)
    c.tube((2.77, cote * 1.2, P + 1.98), (2.95, cote * 1.2, P + 1.98), 0.11, 'blanc')
    for x in (0.6, -2.6):
        echelle(c, x, cote * 1.32, P, P + 0.85)
    canot(c, -0.1, cote * 1.05, P + 0.85, 1.2)
    for x, y, z in ((0.75, 0.75, P + 0.85), (-2.6, 0.8, P + 0.85), (-5.6, 0.7, P), (4.9, 1.2, P + 0.02)):
        manche_a_air(c, x, cote * y, z, 0.36)
    for x, y, z in ((-2.0, 1.05, P + 0.85), (-5.5, 1.25, P), (1.35, 1.1, P + 0.85)):
        radeau(c, x, cote * y, z)
    for x, y, z in ((-3.4, 0.98, P + 0.85), (4.15, 0.75, P + 0.85), (6.9, 1.2, zp(6.9)), (-11.4, 0.85, P)):
        affut(c, x, cote * y, z, cote * math.pi / 2)

cheminee(c, 0.1, P + 0.8, P + 3.1, 0.62, 0.42, 0.35)
cheminee(c, -1.9, P + 0.8, P + 2.85, 0.62, 0.42, 0.35)

# Mâts et câbles
c.tube((1.5, 0, P + 1.6), (1.5, 0, P + 5.9), 0.08, 'gris', r2=0.035, cotes=8)
for cote in (1, -1):
    c.tube((1.05, cote * 0.5, P + 1.6), (1.48, 0, P + 4.2), 0.05, 'gris', cotes=6)
c.tube((1.5, 0, P + 4.2), (1.5, 0, P + 4.28), 0.36, 'sol', cotes=12)
c.tube((1.5, -1.0, P + 5.1), (1.5, 1.0, P + 5.1), 0.028, 'gris', cotes=6)
c.tube((-3.0, 0, P + 1.6), (-3.0, 0, P + 4.6), 0.065, 'gris', r2=0.03, cotes=8)
for y in (-0.35, 0.35):
    c.tube((1.5, y, P + 5.1), (-3.0, y, P + 4.0), 0.008, 'noir', cotes=3)
c.tube((1.5, 0, P + 5.6), (12.9, 0, zp(12.9) + 0.2), 0.008, 'noir', cotes=3)
c.tube((-3.0, 0, P + 4.4), (-13.4, 0, P + 0.9), 0.008, 'noir', cotes=3)
c.tube((-13.3, 0, P), (-13.45, 0, P + 1.0), 0.022, 'gris', cotes=5)

# Plage arrière : catapulte et hydravion
c.tube((-11.2, 0, P), (-11.2, 0, P + 0.22), 0.4, 'gris', cotes=14)
for y in (0.16, -0.16):
    c.boite((-11.2, y, P + 0.32), (2.6, 0.06, 0.12), 'canon')
avion(c, -11.2, 0, P + 0.38, math.pi, plie=True)

TOURELLES = (('Tourelle_A', 7.9, 0.22, 1), ('Tourelle_B', 5.75, 0.95, 1), ('Tourelle_C', -7.2, 0.2, -1))
for _, x, h, _ in TOURELLES:
    c.tube((x, 0, P - 0.2), (x, 0, P + h), 0.74, 'gris', cotes=20)

objets = [c.terminer(racine)]
for nom, x, h, sens in TOURELLES:
    objets.append(tourelle(nom, M, racine, x, P + h, sens=sens, tubes=3, e=0.71, longueur=3.2))
objets.append(radar('Radar_1', M, racine, 1.5, 0, P + 4.38, 1.0, 0.42))
objets.append(radar('Radar_2', M, racine, -3.8, 0, P + 2.35, 0.7, 0.3))
finir('croiseur', racine, objets)
