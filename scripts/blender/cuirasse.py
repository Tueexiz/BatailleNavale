"""
Cuirassé (4 cases). Lancer depuis la racine du projet :
  blender --background --factory-startup --python scripts/blender/cuirasse.py
"""
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from outils import (Coque, Piece, affut, ancre, canot, cheminee, demarrer, echelle, fenetres, finir, hublots,  # noqa: E402
                    manche_a_air, radar, radeau, rambarde, symetrique, tourelle)

M, racine = demarrer('Cuirasse')

P = 1.45  # hauteur du pont principal
c = Piece('Coque', M)
coque = Coque(37, 5.9, P, -1.25)
coque.construire(c)
coque.garde_corps(c, -17.6, 17.6)
zp = coque.z_pont

# Hublots de coque, bollards, chaînes d'ancre, ancres et brise-lames
for cote in (1, -1):
    for i in range(40):
        x = -13 + i * 0.64
        y = cote * (coque.demi_flottaison(x) + (coque.demi_pont(x) - coque.demi_flottaison(x)) * 0.55)
        c.tube((x, y * 0.97, 0.98), (x, y + cote * 0.012, 0.98), 0.032, 'noir', cotes=6)
    for x in (-16, -13.5, 12.2, 15.2):
        for d in (0, 0.3):
            y = cote * (coque.demi_pont(x) - 0.3)
            c.tube((x + d, y, zp(x)), (x + d, y, zp(x) + 0.2), 0.07, 'canon', cotes=8)
    for i in range(14):
        x = 12.6 + i * 0.25
        c.boite((x, cote * 0.32, zp(x) + 0.06), (0.2, 0.09 if i % 2 else 0.04, 0.05), 'noir')
    c.tube((12.4, cote * 0.32, zp(12.4)), (12.4, cote * 0.32, zp(12.4) + 0.28), 0.18, 'canon', cotes=12)
    c.boite((11.3, cote * 0.98, zp(11.3) + 0.18), (0.06, 2.1, 0.42), 'gris', rz=cote * 0.45)

ancre(c, coque, 14.6, 1.45, 1.2)

# Trappes sur les plages avant et arrière
for x, y in ((14.2, 0), (-15.6, 0), (-14.6, 0.7), (-14.6, -0.7), (11.9, 0)):
    c.boite((x, y, zp(x) + 0.08), (0.5, 0.42, 0.12), 'gris', biseau=0.03)

# Superstructure : un socle puis des étages de plus en plus petits
c.prisme(symetrique([(6.3, 0.9), (5.4, 1.9), (3.2, 2.3), (-5.0, 2.3), (-6.6, 1.5)]), P - 0.1, P + 1.0, 'gris', biseau=0.05, dessus='sol')
c.prisme(symetrique([(5.0, 0.7), (4.3, 1.35), (-3.6, 1.45), (-5.2, 1.0)]), P + 1.0, P + 1.95, 'gris', biseau=0.05, dessus='sol')
for cote in (1, -1):
    hublots(c, -4.6, 3.0, cote * 2.3, P + 0.62, 0.62)
    hublots(c, -3.2, 3.8, cote * 1.42, P + 1.5, 0.6)
    for x in (-4.0, -0.4, 2.4):  # portes
        c.boite((x, cote * 2.31, P + 0.42), (0.34, 0.04, 0.66), 'sol', biseau=0.015)

# Bloc passerelle : blockhaus, passerelle vitrée, tour, télépointeur
c.tube((4.75, 0, P + 1.9), (4.75, 0, P + 2.65), 0.62, 'gris', cotes=18, dessus='sol')
c.boite((5.35, 0, P + 2.42), (0.06, 0.7, 0.07), 'noir')
c.prisme(symetrique([(4.35, 0.75), (3.9, 1.2), (1.6, 1.2)]), P + 1.95, P + 2.9, 'gris', dessus='sol')
c.prisme(symetrique([(4.2, 1.0), (3.9, 1.9), (3.1, 1.9)]), P + 2.88, P + 2.98, 'sol', biseau=0)
c.prisme(symetrique([(4.0, 0.7), (3.6, 1.08), (1.9, 1.0)]), P + 2.95, P + 3.75, 'gris', dessus='sol')
fenetres(c, 4.0, 0, P + 3.42, 1.3, 7, h=0.2)
for cote in (1, -1):
    fenetres(c, 3.81, cote * 0.9, P + 3.42, 0.46, 2, rz=cote * 0.76, h=0.2)
    for i in range(5):
        c.boite((3.3 - i * 0.3, cote * (1.065 - i * 0.014), P + 3.42), (0.22, 0.03, 0.2), 'vitre')
    c.boite((3.5, cote * 1.88, P + 3.1), (0.75, 0.03, 0.26), 'gris')
    c.tube((3.5, cote * 1.6, P + 2.95), (3.5, cote * 1.6, P + 3.3), 0.05, 'canon', cotes=6)
    c.tube((3.4, cote * 1.6, P + 3.36), (3.62, cote * 1.6, P + 3.36), 0.13, 'blanc')
c.prisme(symetrique([(3.5, 0.55), (3.2, 0.8), (2.1, 0.75)]), P + 3.75, P + 5.3, 'gris', haut=(0.82, 0.8), dessus='sol')
c.tube((2.8, 0, P + 5.0), (2.8, 0, P + 5.12), 0.95, 'sol', cotes=18)
c.tube((2.8, 0, P + 5.25), (2.8, 0, P + 5.75), 0.5, 'gris', cotes=16, dessus='sol')
c.boite((2.85, 0, P + 5.9), (0.5, 0.62, 0.36), 'gris', biseau=0.05)
c.boite((2.9, 0, P + 5.92), (0.2, 1.9, 0.18), 'gris', biseau=0.03)
for cote in (1, -1):
    c.boite((3.0, cote * 0.88, P + 5.92), (0.05, 0.1, 0.1), 'vitre')

# Mât avant tripode, vergues, antennes
c.tube((1.75, 0, P + 1.9), (1.75, 0, P + 8.6), 0.11, 'gris', r2=0.045, cotes=8)
for cote in (1, -1):
    c.tube((1.0, cote * 0.7, P + 1.9), (1.72, 0, P + 6.4), 0.07, 'gris', r2=0.05, cotes=6)
c.tube((1.75, 0, P + 6.35), (1.75, 0, P + 6.45), 0.5, 'sol', cotes=12)
for z, l in ((P + 7.2, 1.5), (P + 7.9, 0.95)):
    c.tube((1.75, -l, z), (1.75, l, z), 0.035, 'gris', cotes=6)
    for cote in (1, -1):
        c.tube((1.75, cote * l * 0.9, z), (1.75, cote * l * 0.9, z + 0.35), 0.015, 'canon', cotes=4)

# Deux cheminées, plateformes et projecteurs
cheminee(c, 0.2, P + 1.9, P + 5.0)
cheminee(c, -2.5, P + 1.9, P + 4.7)
for cote in (1, -1):
    y = cote * 0.95
    c.boite((-1.15, cote * 0.85, P + 2.9), (0.8, 0.9, 0.06), 'sol')
    c.tube((-1.15, y, P + 1.9), (-1.15, y, P + 2.9), 0.08, 'gris', cotes=6)
    c.tube((-1.3, y, P + 3.15), (-0.98, y, P + 3.2), 0.2, 'canon', cotes=12)
    c.tube((-0.98, y, P + 3.2), (-0.96, y, P + 3.2), 0.17, 'blanc', cotes=12)

# Bloc arrière : second télépointeur et grand mât
c.prisme(symetrique([(-3.8, 0.75), (-5.0, 0.7)]), P + 1.95, P + 3.0, 'gris', haut=(0.9, 0.9), dessus='sol')
c.tube((-4.5, 0, P + 3.0), (-4.5, 0, P + 3.5), 0.36, 'gris', cotes=14)
c.boite((-4.5, 0, P + 3.65), (0.4, 0.5, 0.32), 'gris', biseau=0.04)
c.boite((-4.5, 0, P + 3.67), (0.17, 1.5, 0.16), 'gris', biseau=0.03)
c.tube((-3.75, 0, P + 1.9), (-3.75, 0, P + 6.9), 0.09, 'gris', r2=0.035, cotes=8)
c.tube((-3.75, -0.95, P + 5.8), (-3.75, 0.95, P + 5.8), 0.03, 'gris', cotes=6)

# Câbles entre les mâts, vers la proue et la poupe, et mât de pavillon
for y in (-0.5, 0.5):
    c.tube((1.75, y, P + 7.9), (-3.75, y, P + 5.8), 0.009, 'noir', cotes=3)
c.tube((1.75, 0, P + 8.3), (17.3, 0, zp(17.3) + 0.25), 0.009, 'noir', cotes=3)
c.tube((-3.75, 0, P + 6.6), (-17.9, 0, P + 1.0), 0.009, 'noir', cotes=3)
c.tube((-17.9, 0, P), (-18.1, 0, P + 1.3), 0.025, 'gris', cotes=5)

# Vie à bord : rambardes d'étage, échelles, ventilations, radeaux, caissons et tuyaux
for cote in (1, -1):
    rambarde(c, [(5.35, cote * 1.85), (3.2, cote * 2.24), (-5.0, cote * 2.24), (-6.5, cote * 1.46)], P + 1.0)
    rambarde(c, [(4.2, cote * 1.28), (-3.6, cote * 1.38), (-5.1, cote * 0.96)], P + 1.95)
    rambarde(c, [(3.85, cote * 1.15), (1.65, cote * 1.15)], P + 2.9)
    for x in (-5.4, 1.4, 3.6):
        echelle(c, x, cote * (1.47 if x > -4 else 0.98), P + 1.0, P + 1.95)
    for x, y, z in ((-6.9, 1.0, P), (-7.4, 0.5, P), (-3.2, 0.9, P + 1.95), (1.15, 0.95, P + 1.95), (6.75, 1.75, P + 0.05), (-12.6, 1.5, P)):
        manche_a_air(c, x, cote * y, z)
    for x, y, z, rz in ((-1.9, 1.2, P + 1.95, 0), (-0.1, 1.2, P + 1.95, 0), (-4.7, 1.75, P + 1.0, 0.1), (-7.2, 1.85, P, 0), (6.6, 2.15, P + 0.05, -0.2)):
        radeau(c, x, cote * y, z, cote * rz)
    for x, y, z in ((1.35, 2.0, P + 1.0), (-0.55, 2.0, P + 1.0), (3.6, 1.8, P + 1.0), (-13.4, 0.9, P), (10.9, 1.5, zp(10.9))):
        c.boite((x, cote * y, z + 0.12), (0.34, 0.2, 0.24), 'gris', biseau=0.02)
    for z in (P + 0.86, P + 1.8):  # tuyaux le long des parois
        c.tube((-4.4, cote * (2.32 if z < 2.5 else 1.46), z), (2.9, cote * (2.32 if z < 2.5 else 1.40), z), 0.02, 'gris', cotes=5)
    c.prisme([(5.2, cote * 0.1), (5.2, cote * 0.5), (4.9, cote * 0.5), (4.9, cote * 0.1)], P + 2.6, P + 2.8, 'canon', biseau=0.02)
# Grue à canots derrière la seconde cheminée
c.tube((-5.6, 0, P + 1.0), (-5.6, 0, P + 2.5), 0.1, 'gris', cotes=8)
c.tube((-5.6, 0, P + 1.5), (-7.4, 0, P + 3.1), 0.05, 'gris', cotes=6)
c.tube((-5.6, 0, P + 2.5), (-7.4, 0, P + 3.1), 0.012, 'noir', cotes=3)
c.tube((-7.4, 0, P + 3.1), (-7.4, 0, P + 2.2), 0.01, 'noir', cotes=3)

# Canots et défense antiaérienne
for cote in (1, -1):
    canot(c, -3.1, cote * 1.85, P + 1.0)
    for x, y, z in ((-5.7, 0.95, P + 1.0), (5.35, 1.15, P + 1.0), (-8.0, 1.75, P), (9.3, 1.65, zp(9.3)), (-14.6, 1.75, P)):
        affut(c, x, cote * y, z, cote * math.pi / 2)

# Barbettes : les socles blindés des trois tourelles principales
TOURELLES = (('Tourelle_A', 9.6, 0.25, 1), ('Tourelle_B', 7.1, 1.45, 1), ('Tourelle_C', -9.6, 0.3, -1))
for _, x, h, _ in TOURELLES:
    c.tube((x, 0, P - 0.2), (x, 0, P + h), 1.12, 'gris', cotes=24)

objets = [c.terminer(racine)]
for nom, x, h, sens in TOURELLES:
    objets.append(tourelle(nom, M, racine, x, P + h, sens=sens))
for i, x in enumerate((2.4, 0.3, -1.4)):  # artillerie secondaire, trois de chaque côté
    for cote, n in ((1, 'G'), (-1, 'D')):
        t = tourelle(f'Tourelle_{n}{i + 1}', M, racine, x, P + 1.02, tubes=2, e=0.42, y=cote * 1.9, longueur=3.0)
        t.rotation_euler.z = cote * math.radians(62 if i < 2 else 100)
        objets.append(t)
objets.append(radar('Radar_1', M, racine, 1.75, 0, P + 6.55, 1.4, 0.55))
objets.append(radar('Radar_2', M, racine, -4.5, 0, P + 3.95, 0.9, 0.4))

finir('cuirasse', racine, objets)
