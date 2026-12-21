"""
Sous-marin en surface (3 cases). Lancer depuis la racine du projet :
  blender --background --factory-startup --python scripts/blender/sous_marin.py
"""
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from outils import LEGER, Piece, affut, demarrer, echelle, finir, lisse, radar, rambarde, tourelle  # noqa: E402

M, racine = demarrer('SousMarin')
c = Piece('Coque', M)
L, B, PONT = 27.8, 1.75, 0.92


def largeur(t):
    """Demi-largeur de la coque : fine aux deux bouts, t = 0 à la poupe."""
    return B * max(0.0, math.sin(math.pi / 2 * min(1, t / 0.34))) ** 0.75 * max(0.0, 1 - max(0, (t - 0.6) / 0.4) ** 2.1)


def pont(t):
    return PONT + 0.42 * lisse(0.72, 1, t) - 0.12 * lisse(0.2, 0, t)


# Coque : un flotteur arrondi, puis une carène étroite qui porte le pont
n = 30 if LEGER else 72
sommets, faces, mats = [], [], []
bandes = ['carene', 'carene', 'noir', 'sombre', 'sombre', 'sombre', 'sombre']
k = len(bandes) + 1
for i in range(n + 1):
    t = i / n
    w, zp = largeur(t), pont(t)
    bout = lisse(0.85, 1, t)
    haut = max(0.04, w * (0.56 + 0.2 * bout))
    section = [(-1.15, 0), (-0.85, w * 0.62), (-0.12, w * 0.98), (0.1, w), (0.36, w * 0.88), (0.52, w * 0.66 + 0.02), (0.6, haut + 0.05), (zp, haut)]
    for cote in (1, -1):
        for z, y in section:
            x = (t - 0.5) * L - 1.5 * bout * (zp - z) / (zp + 1.15) + 1.2 * lisse(0.15, 0, t) * max(0, 0.4 - z) / 1.5
            sommets.append((x, cote * y, z))
for i in range(n):
    for s in (0, k):
        a, b = i * 2 * k + s, (i + 1) * 2 * k + s
        for j, m in enumerate(bandes):
            faces.append((a + j, b + j, b + j + 1, a + j + 1))
            mats.append(m)
    a, b = i * 2 * k + k - 1, (i + 1) * 2 * k + k - 1  # le pont relie les deux bords
    faces.append((a, b, b + k, a + k))
    mats.append('sol')
for j, m in enumerate(bandes):
    faces.append((j, j + 1, k + j + 1, k + j))
    mats.append(m)
c.maillage(sommets, faces, mats)


def zx(x):
    return pont(x / L + 0.5)


def demi(x):
    return largeur(x / L + 0.5) * 0.56


# Caillebotis du pont, fentes d'évacuation de l'eau, panneaux
for i in range(62):
    x = -10.5 + i * 0.36
    if abs(x - 0.6) > 2.1 and demi(x) > 0.2:
        c.boite((x, 0, zx(x) + 0.012), (0.05, demi(x) * 1.75, 0.02), 'noir')
for cote in (1, -1):
    for i in range(44):
        x = -9.2 + i * 0.45
        c.boite((x, cote * (demi(x) + 0.018), 0.73), (0.26, 0.03, 0.075), 'noir')
    for i in range(6):  # tubes lance-torpilles et ballasts
        c.boite((-5 + i * 2.1, cote * B * 0.995, 0.16), (1.3, 0.03, 0.05), 'noir')
    c.boite((10.8, cote * 0.62, 0.72), (1.5, 0.5, 0.06), 'sombre', biseau=0.02)  # barres de plongée
    y = [(x, cote * max(0.05, demi(x) - 0.06)) for x in (3.4, 7.0, 10.0, 12.4)]
    rambarde(c, y, zx(7) + 0.02, 0.3, 0.8)
    rambarde(c, [(-3.4, cote * (demi(-3.4) - 0.06)), (-9.5, cote * (demi(-9.5) - 0.06))], zx(-6), 0.3, 0.8)
for x in (9.2, -4.6, -8.4):
    c.tube((x, 0, zx(x)), (x, 0, zx(x) + 0.13), 0.26, 'sombre', cotes=14)
    c.tube((x - 0.1, 0.14, zx(x) + 0.16), (x - 0.1, -0.14, zx(x) + 0.16), 0.02, 'canon', cotes=5)


def ovale(x0, x1, w, nb=20):
    """Contour en goutte d'eau : arrondi devant, effilé derrière."""
    points = []
    for i in range(nb):
        a = 2 * math.pi * i / nb
        x = math.cos(a)
        points.append(((x0 + x1) / 2 + x * (x1 - x0) / 2, w * math.sin(a) * (1 if x > 0 else 1 - 0.35 * x * x)))
    return points


# Kiosque : massif, baignoire ouverte, plateforme arrière (« jardin d'hiver »)
c.prisme(ovale(-1.5, 2.4, 0.72), PONT - 0.05, PONT + 1.15, 'sombre', haut=(0.95, 0.95), biseau=0.03, dessus='sol')
c.prisme(ovale(-0.2, 2.25, 0.68), PONT + 1.12, PONT + 1.75, 'sombre', haut=(1.02, 1.02), biseau=0.03, dessus='noir')
c.prisme(ovale(-3.0, -0.1, 0.74), PONT + 1.06, PONT + 1.14, 'sombre', biseau=0.01, dessus='sol')
for cote in (1, -1):
    c.tube((-2.2, cote * 0.4, PONT), (-2.2, cote * 0.4, PONT + 1.08), 0.05, 'sombre', cotes=6)
    rambarde(c, [(-0.2, cote * 0.66), (-1.6, cote * 0.68), (-2.6, cote * 0.46), (-2.95, 0)], PONT + 1.14, 0.36, 0.4)
    for i in range(3):
        c.boite((1.5 - i * 0.42, cote * (0.70 - i * 0.004), PONT + 1.5), (0.17, 0.03, 0.1), 'vitre')
    c.tube((0.9, cote * 0.73, PONT + 0.82), (0.9, cote * 0.76, PONT + 0.82), 0.16, 'blanc', cotes=14)  # bouées
    c.tube((0.9, cote * 0.74, PONT + 0.82), (0.9, cote * 0.775, PONT + 0.82), 0.09, 'sombre', cotes=14)
    echelle(c, -0.4, cote * 0.74, PONT, PONT + 1.1)
for x, h, r in ((1.2, 3.5, 0.055), (0.7, 3.1, 0.05)):  # périscopes
    c.tube((x, 0, PONT + 1.6), (x, 0, PONT + h - 0.5), r * 1.7, 'canon', cotes=10)
    c.tube((x, 0, PONT + h - 0.5), (x, 0, PONT + h), r, 'canon', cotes=8)
    c.boite((x + 0.04, 0, PONT + h + 0.04), (0.14, 0.09, 0.13), 'canon', biseau=0.02)
    c.boite((x + 0.12, 0, PONT + h + 0.05), (0.02, 0.06, 0.07), 'vitre')
c.tube((0.1, 0.3, PONT + 1.6), (0.1, 0.3, PONT + 3.2), 0.016, 'canon', cotes=4)
affut(c, -1.1, 0, PONT + 1.14, 2.5)
affut(c, -2.2, 0, PONT + 1.14, math.pi)

# Câbles du kiosque vers la proue et la poupe, coupe-filet, gouvernail
c.tube((2.1, 0, PONT + 1.75), (13.0, 0, zx(13) + 0.15), 0.01, 'noir', cotes=3)
for y in (0.35, -0.35):
    c.tube((-0.1, y, PONT + 1.75), (-12.6, 0, zx(-12.6) + 0.1), 0.01, 'noir', cotes=3)
c.prisme([(13.3, 0.03), (12.2, 0.03), (12.2, -0.03), (13.3, -0.03)], zx(12.8) - 0.05, zx(12.8) + 0.3, 'sombre', haut=(0.35, 1), biseau=0)
c.boite((-12.4, 0, 0.1), (1.0, 0.09, 1.5), 'sombre', biseau=0.02)

objets = [c.terminer(racine)]
objets.append(tourelle('Tourelle_A', M, racine, 4.3, PONT + 0.12, tubes=1, e=0.42, longueur=3.4))
objets.append(radar('Radar_1', M, racine, 0.25, 0, PONT + 2.0, 0.55, 0.26))
finir('sous-marin', racine, objets)
