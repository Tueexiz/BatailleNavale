"""
Porte-avions (5 cases). Lancer depuis la racine du projet :
  blender --background --factory-startup --python scripts/blender/porte_avions.py
"""
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from outils import (Coque, Piece, affut, ancre, avion, canot, demarrer, echelle, fenetres, finir, hublots,  # noqa: E402
                    radar, radeau, rambarde, symetrique, tourelle)

M, racine = demarrer('PorteAvions')
c = Piece('Coque', M)
coque = Coque(45.5, 6.2, 1.9, -1.4, tonture=0.75)
coque.construire(c, mat_pont='sol')
ancre(c, coque, 18.6, 1.6, 1.2)

# Hangar : parois en retrait et grandes ouvertures sombres
V = 3.25  # hauteur du pont d'envol
c.prisme(symetrique([(17.5, 1.5), (14, 2.5), (-19, 2.6), (-21, 2.0)]), 1.85, V - 0.15, 'gris', biseau=0)
for cote in (1, -1):
    for i in range(11):
        x = -17 + i * 2.9
        c.boite((x, cote * 2.56, 2.55), (1.7, 0.12, 0.85), 'noir' if i % 4 else 'sol', biseau=0.02)
    for i in range(16):  # montants qui portent le pont d'envol
        x = -18.5 + i * 2.2
        c.tube((x, cote * coque.demi_pont(x) * 0.97, 1.85), (x, cote * 3.5, V - 0.12), 0.05, 'gris', cotes=6)
    hublots(c, -15, 12, cote * 2.98, 1.1, 0.7)
    c.tube((19.5, cote * 1.0, 2.3), (21.5, cote * 1.4, V - 0.1), 0.08, 'gris', cotes=6)

# Pont d'envol, un peu plus large à bâbord
contour = [(23.4, 1.7), (22.9, 2.2), (15, 3.5), (8, 4.15), (-9, 4.15), (-17, 3.6), (-22.8, 3.2), (-23.4, 2.6),
           (-23.4, -2.6), (-22.8, -3.2), (-14, -3.6), (-6, -4.15), (9, -4.15), (15, -3.5), (22.9, -2.2), (23.4, -1.7)]
c.prisme(contour, V - 0.18, V, 'gris', biseau=0.05, dessus='pont')

# Marquages : axe pointillé, bords, seuil d'appontage ; ascenseurs et brins d'arrêt
h = V + 0.008
for i in range(22):
    c.boite((-20.5 + i * 2.0, 0, h), (1.15, 0.12, 0.012), 'blanc')
for cote in (1, -1):
    c.boite((-1.5, cote * 2.5, h), (39, 0.07, 0.012), 'blanc')
for i in range(9):
    c.boite((-22.3, (i - 4) * 0.55, h), (1.1, 0.28, 0.012), 'blanc')
for x in (14.5, -2.5, -13.5):
    for d, dim in (((1.5, 0), (0.05, 2.9, 0.014)), ((-1.5, 0), (0.05, 2.9, 0.014)), ((0, 1.45), (3.0, 0.05, 0.014)), ((0, -1.45), (3.0, 0.05, 0.014))):
        c.boite((x + d[0], d[1], h + 0.002), dim, 'noir')
for i in range(8):
    c.tube((-20 + i * 1.1, -2.9, V + 0.035), (-20 + i * 1.1, 2.9, V + 0.035), 0.014, 'noir', cotes=4)
for y in (1.1, -1.1):  # rails des catapultes
    c.boite((18.2, y, h), (8, 0.09, 0.014), 'noir')

# Îlot à tribord : étages, passerelle, cheminée et mât
T = -3.35
def ilot(points):
    """Contour symétrique autour de l'axe de l'îlot."""
    return [(x, T + y) for x, y in symetrique(points)]


c.prisme(ilot([(6.6, 0.35), (6.1, 0.72), (-0.4, 0.72), (-0.9, 0.4)]), V - 0.05, V + 1.1, 'gris', dessus='sol')
c.prisme(ilot([(6.0, 0.35), (5.6, 0.66), (0.2, 0.62)]), V + 1.1, V + 2.0, 'gris', dessus='sol')
c.prisme(ilot([(5.9, 0.4), (5.5, 0.8), (3.4, 0.8)]), V + 2.0, V + 2.75, 'gris', dessus='sol')
fenetres(c, 5.9, T, V + 2.45, 0.72, 5, h=0.2)
for cote in (1, -1):
    for i in range(6):
        c.boite((5.25 - i * 0.31, T + cote * 0.8, V + 2.45), (0.24, 0.03, 0.2), 'vitre')
    for z in (V + 0.6, V + 1.6):
        hublots(c, 0.5, 5.3, T + cote * (0.72 if z < V + 1 else 0.655), z, 0.6) if cote < 0 else None
    for i in range(8):  # côté pont : hublots un par un (l'axe n'est pas au centre du navire)
        c.tube((0.5 + i * 0.65, T + 0.70, V + 0.6), (0.5 + i * 0.65, T + 0.73, V + 0.6), 0.034, 'vitre', cotes=6)
    rambarde(c, [(5.9, T + cote * 0.6), (3.4, T + cote * 0.76)], V + 2.75)
    rambarde(c, [(3.2, T + cote * 0.6), (0.2, T + cote * 0.58)], V + 2.0)
echelle(c, 4.4, T + 0.75, V, V + 1.1)
c.boite((2.6, T + 0.73, V + 0.35), (0.34, 0.04, 0.66), 'sol', biseau=0.015)
fut = [(1.9 + 1.25 * math.cos(i * math.pi / 9), T + 0.6 * math.sin(i * math.pi / 9)) for i in range(18)]
c.prisme(fut, V + 2.0, V + 3.6, 'gris', haut=(0.94, 0.94), glisse=-0.2, biseau=0)
c.prisme([(x - 0.2, y) for x, y in fut], V + 3.3, V + 3.75, 'noir', biseau=0.04)
c.tube((4.1, T, V + 2.7), (4.1, T, V + 6.2), 0.1, 'gris', r2=0.04, cotes=8)
for d in (0.45, -0.45):
    c.tube((3.6, T + d, V + 2.7), (4.08, T, V + 4.6), 0.055, 'gris', cotes=6)
c.tube((4.1, T, V + 4.5), (4.1, T, V + 4.6), 0.5, 'sol', cotes=12)
c.tube((4.1, T - 1.0, V + 5.5), (4.1, T + 1.0, V + 5.5), 0.03, 'gris', cotes=6)
c.tube((5.1, T, V + 2.7), (5.1, T, V + 3.1), 0.3, 'gris', cotes=12)
c.boite((5.1, T, V + 3.2), (0.3, 1.1, 0.2), 'gris', biseau=0.04)

# Galeries de défense antiaérienne sous le bord du pont
for cote in (1, -1):
    for x in (-15.5, -11.5, -6.5, 10.5, 14.5):
        y = cote * (4.35 if abs(x) < 11 else 3.85)
        c.boite((x, y - cote * 0.2, V - 0.42), (1.9, 0.95, 0.1), 'sol')
        for d in (-0.5, 0.5):
            affut(c, x + d, y, V - 0.38, cote * math.pi / 2)
    for x in (-9, 5.5):
        radeau(c, x, cote * 4.22, V - 0.35)
canot(c, 1.5, 3.7, V - 0.95)
canot(c, -0.5, 3.7, V - 0.95)

# Avions : parking à l'arrière (ailes repliées) et décollage à l'avant
for i in range(4):
    for j, y in enumerate((2.45, 1.25, -1.9)):
        avion(c, -16.6 + i * 2.1 + j * 0.25, y, V, rz=0.25 if y > 0 else -0.2, plie=True)
for x, y in ((8.6, 0), (12.0, 1.3), (12.2, -1.5), (18.5, 1.1)):
    avion(c, x, y, V)

objets = [c.terminer(racine)]
for i, (x, z) in enumerate(((9.2, V), (7.7, V + 0.45), (-2.4, V + 0.45), (-3.9, V))):  # canons doubles autour de l'îlot
    avant = x > 0
    objets.append(tourelle(f'Tourelle_{i + 1}', M, racine, x, z, sens=1 if avant else -1, tubes=2, e=0.44, y=T - 0.05, longueur=2.8))
objets.append(radar('Radar_1', M, racine, 4.1, T, V + 4.75, 1.3, 0.6))
objets.append(radar('Radar_2', M, racine, 0.2, T, V + 2.35, 0.8, 0.4))
finir('porte-avions', racine, objets)
