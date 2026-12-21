"""
Torpilleur (2 cases). Lancer depuis la racine du projet :
  blender --background --factory-startup --python scripts/blender/torpilleur.py
"""
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from outils import (Coque, Piece, affut, ancre, canot, cheminee, demarrer, echelle, fenetres, finir,  # noqa: E402
                    hublots, manche_a_air, radar, radeau, rambarde, symetrique, tourelle)

M, racine = demarrer('Torpilleur')
P = 0.85
c = Piece('Coque', M)
coque = Coque(17.8, 2.5, P, -0.7, elan=1.0, tonture=0.5, gaillard=(2.6, 0.62))  # pont avant surélevé
coque.construire(c, mat_pont='sol')
coque.garde_corps(c, -8.5, 2.2, 0.42)
coque.garde_corps(c, 3.0, 8.4, 0.42)
ancre(c, coque, 6.8, 1.25, 0.8)
zp = coque.z_pont
G = zp(3.4)  # hauteur du gaillard

for cote in (1, -1):
    for i in range(11):
        x = 2.9 + i * 0.36
        y = cote * coque.bord(x, 1.1)
        c.tube((x, y * 0.97, 1.1), (x, y + cote * 0.012, 1.1), 0.028, 'noir', cotes=6)
    for x in (-7.6, 6.6):
        for d in (0, 0.2):
            y = cote * (coque.demi_pont(x) - 0.2)
            c.tube((x + d, y, zp(x)), (x + d, y, zp(x) + 0.14), 0.045, 'canon', cotes=8)
    for i in range(7):
        x = 6.3 + i * 0.2
        c.boite((x, cote * 0.16, zp(x) + 0.04), (0.16, 0.06 if i % 2 else 0.03, 0.04), 'noir')

# Château : rouf, passerelle vitrée, télépointeur
c.prisme(symetrique([(4.1, 0.45), (3.7, 0.8), (1.7, 0.8)]), G - 0.25, G + 0.7, 'gris', dessus='sol')
c.prisme(symetrique([(3.75, 0.4), (3.4, 0.68), (2.1, 0.66)]), G + 0.7, G + 1.35, 'gris', dessus='sol')
c.prisme(symetrique([(3.6, 0.6), (3.3, 1.05), (2.7, 1.05)]), G + 0.68, G + 0.74, 'sol', biseau=0)
fenetres(c, 3.75, 0, G + 1.08, 0.72, 5, h=0.17)
c.tube((2.7, 0, G + 1.35), (2.7, 0, G + 1.65), 0.27, 'gris', cotes=12, dessus='sol')
c.boite((2.72, 0, G + 1.75), (0.26, 0.34, 0.2), 'gris', biseau=0.03)
c.boite((2.74, 0, G + 1.77), (0.11, 0.9, 0.1), 'gris', biseau=0.02)
c.prisme(symetrique([(1.75, 0.55), (-3.4, 0.6), (-3.8, 0.35)]), P - 0.05, P + 0.5, 'gris', dessus='sol')
for cote in (1, -1):
    for i in range(4):
        c.boite((3.15 - i * 0.28, cote * 0.68, G + 1.08), (0.2, 0.03, 0.17), 'vitre')
    hublots(c, 2.0, 3.6, cote * 0.8, G + 0.35, 0.42)
    c.boite((3.0, cote * 1.04, G + 0.85), (0.55, 0.03, 0.22), 'gris')
    c.tube((2.85, cote * 0.88, G + 0.98), (3.0, cote * 0.88, G + 0.98), 0.09, 'blanc')
    rambarde(c, [(3.3, cote * 0.62), (2.1, cote * 0.6)], G + 1.35, 0.24, 0.35)
    echelle(c, 1.9, cote * 0.83, P, G + 0.7)
    canot(c, 0.9, cote * 0.95, P + 0.1, 1.0)
    for x in (1.3, -0.5, -1.2):
        manche_a_air(c, x, cote * 0.42, P + 0.5, 0.28)
    for x, y, z in ((-3.2, 0.85, P), (-0.2, 0.9, P)):
        radeau(c, x, cote * y, z)
    affut(c, -0.55, cote * 0.95, P, cote * math.pi / 2)
    affut(c, 1.55, cote * 0.7, G + 0.0, cote * math.pi / 2)
    for i in range(6):  # grenades anti-sous-marines sur leurs rails
        x = -8.3 + i * 0.22
        c.tube((x, cote * 0.18, P + 0.17), (x, cote * 0.46, P + 0.17), 0.095, 'canon', cotes=8)
    for y in (0.2, 0.44):
        c.boite((-7.75, cote * y, P + 0.06), (1.5, 0.03, 0.06), 'gris')

cheminee(c, 0.6, P + 0.45, P + 2.35, 0.42, 0.3, 0.32)
cheminee(c, -1.0, P + 0.45, P + 2.15, 0.42, 0.3, 0.32)

# Mâts et câbles
c.tube((1.75, 0, G), (1.6, 0, G + 3.6), 0.06, 'gris', r2=0.026, cotes=8)
for cote in (1, -1):
    c.tube((1.35, cote * 0.4, G), (1.66, 0, G + 2.2), 0.035, 'gris', cotes=6)
c.tube((1.64, -0.7, G + 2.9), (1.64, 0.7, G + 2.9), 0.022, 'gris', cotes=6)
c.tube((-3.0, 0, P + 0.5), (-3.0, 0, P + 2.7), 0.04, 'gris', r2=0.02, cotes=6)
for y in (-0.3, 0.3):
    c.tube((1.64, y, G + 2.9), (-3.0, y * 0.3, P + 2.6), 0.007, 'noir', cotes=3)
c.tube((1.6, 0, G + 3.4), (8.3, 0, zp(8.3) + 0.15), 0.007, 'noir', cotes=3)
c.tube((-8.6, 0, P), (-8.7, 0, P + 0.8), 0.018, 'gris', cotes=5)

objets = [c.terminer(racine)]
objets.append(tourelle('Tourelle_A', M, racine, 5.35, zp(5.35) + 0.08, tubes=1, e=0.46, longueur=3.0))
objets.append(tourelle('Tourelle_B', M, racine, -4.9, P + 0.08, sens=-1, tubes=1, e=0.46, longueur=3.0))
objets.append(tourelle('Tourelle_C', M, racine, -3.35, P + 0.58, sens=-1, tubes=1, e=0.46, longueur=3.0))

# Lance-torpilles : quatre tubes sur un affût tournant
for i, x in enumerate((-2.15,)):
    z = P + 0.62
    t = Piece(f'Tourelle_T{i + 1}', M, (x, 0, z))
    t.tube((x, 0, z - 0.12), (x, 0, z), 0.28, 'sol', cotes=14)
    for j in range(4):
        y = (j - 1.5) * 0.16
        t.tube((x - 0.8, y, z + 0.1), (x + 0.75, y, z + 0.1), 0.075, 'canon', cotes=10)
        t.tube((x + 0.74, y, z + 0.1), (x + 0.765, y, z + 0.1), 0.055, 'noir', cotes=10)
    t.boite((x - 0.1, 0, z + 0.2), (0.4, 0.5, 0.1), 'gris', biseau=0.03)
    ob = t.terminer(racine)
    ob.rotation_euler.z = math.radians(90)
    objets.append(ob)
objets.append(radar('Radar_1', M, racine, 1.62, 0, G + 2.25, 0.7, 0.3))
finir('torpilleur', racine, objets)
