"""
La flotte, façon film d'animation : navires ronds, trapus et colorés, avec un équipage.
Lancer depuis la racine du projet (un ou plusieurs noms, voir MODELES et LOOKS en bas) :
  blender --background --factory-startup --python scripts/blender/flotte.py -- cuirasse [--leger]

Repère : comme outils.py (X = proue, Z = 0 à la flottaison, 10 unités = 1 case).
Toutes les couleurs mates sont écrites dans les sommets : un seul matériau « peinture » pour
tout le navire, donc très peu d'appels de dessin. Restent à part le bois (image) et les vitres (brillantes).
"""
import math
import os
import sys

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import bmesh  # noqa: E402
import bpy  # noqa: E402
import numpy as np  # noqa: E402
from mathutils import Matrix, Vector  # noqa: E402

from outils import LEGER, Coque, Piece, activer, exporter, image, lisse, materiau, ombres_de_contact  # noqa: E402

DOSSIER = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'public', 'modeles'))

COULEURS = {  # les 3 couleurs du site (bleu, blanc cassé, rose) et leurs voisines
    'marine': '#1f4a63', 'bleu': '#5fa3ba', 'ciel': '#a9d3df', 'ardoise': '#47708a',
    'creme': '#f6efdf', 'rose': '#e0357f', 'corail': '#f07f9f', 'miel': '#d9a45f', 'brun': '#8a5a38',
    'nuit': '#16303f', 'acier': '#7f98a5', 'peau': '#f2bd95', 'jaune': '#f4c44e', 'dauphin': '#5d8fa8',
    'beton': '#b9b8ad', 'poutre': '#6d4c36', 'acier_cale': '#3f667c',
}


def lineaire(hexa):
    """Couleur web (sRGB) → couleur linéaire attendue par Blender."""
    v = [int(hexa[i:i + 2], 16) / 255 for i in (1, 3, 5)]
    return tuple(c / 12.92 if c <= 0.04045 else ((c + 0.055) / 1.055) ** 2.4 for c in v)


def texture_bois(t=256, lattes=4):
    """Pont en grosses lattes couleur miel, joints doux, deux ou trois veines dessinées."""
    alea = np.random.default_rng(3)
    pas = t // lattes
    ton = np.ones((t, t))
    for i in range(lattes):
        y = i * pas
        ton[y:y + pas] += alea.uniform(-0.09, 0.09)
        for _ in range(3):  # veines
            v = y + int(alea.integers(12, pas - 8))
            a = int(alea.integers(0, t))
            ton[v:v + 2, np.arange(a, a + int(alea.integers(50, 130))) % t] -= 0.10
        ton[y:y + 5] = 0.60
        x = int(alea.integers(0, t - 6))
        ton[y:y + pas, x:x + 5] = 0.60
    return image('bois', ton[..., None] * np.array([0.86, 0.60, 0.34]))


def palette():
    bois = texture_bois()
    mats = {nom: materiau(nom, lineaire(c), 0.0, 0.55) for nom, c in COULEURS.items()}
    mats['teck'] = materiau('teck', (1, 1, 1), 0.0, 0.7, (bois, bois), relief=0.0)
    mats['pont'] = mats['teck']
    mats['vitre'] = materiau('vitre', lineaire('#12394d'), 0.0, 0.08)
    if 'lueur' in COULEURS:  # une peinture qui éclaire (Abysse, projecteurs de la cale)
        bsdf = next(n for n in mats['lueur'].node_tree.nodes if n.type == 'BSDF_PRINCIPLED')
        bsdf.inputs['Emission Color'].default_value = (*lineaire(COULEURS['lueur']), 1)
        bsdf.inputs['Emission Strength'].default_value = 1.0
    return mats


# ---------------------------------------------------------------- Formes rondes


def bulle(cx, a, b, cy=0.0, n=3.6, nb=28):
    """Contour de rectangle très arrondi (superellipse) : la base de toutes les superstructures."""
    nb = nb // 2 if LEGER else nb
    f = lambda v: math.copysign(abs(v) ** (2 / n), v)
    return [(cx + a * f(math.cos(i * math.tau / nb)), cy + b * f(math.sin(i * math.tau / nb))) for i in range(nb)]


class Forme(Piece):
    def bloc(self, contour, z0, z1, mat, haut=(1, 1), glisse=0.0, arrondi=0.25, dessus=None, seg=3):
        """Volume de contour libre dont le bord supérieur est arrondi."""
        cx = sum(p[0] for p in contour) / len(contour)
        cy = sum(p[1] for p in contour) / len(contour)
        bm = bmesh.new()
        etages = [(z0, 1, 0.0)] + [
            (z1 - arrondi + arrondi * math.sin(k / seg * math.pi / 2), 1, arrondi * (1 - math.cos(k / seg * math.pi / 2)))
            for k in range(seg + 1)]
        rangs = []
        for z, _, creux in etages:
            h = (z - z0) / (z1 - z0)
            rang = []
            for x, y in contour:
                kx, ky = 1 + (haut[0] - 1) * h, 1 + (haut[1] - 1) * h
                dx, dy = (x - cx) * kx, (y - cy) * ky
                d = math.hypot(dx, dy) or 1
                rang.append(bm.verts.new((cx + dx * (1 - creux / d) + glisse * h, cy + dy * (1 - creux / d), z)))
            rangs.append(rang)
        n = len(contour)
        for bas, som in zip(rangs, rangs[1:]):
            for i in range(n):
                bm.faces.new((bas[i], bas[(i + 1) % n], som[(i + 1) % n], som[i]))
        bm.faces.new(rangs[0][::-1])
        bm.faces.new(rangs[-1])
        bmesh.ops.recalc_face_normals(bm, faces=bm.faces)
        self._fusionner(bm, mat, None, dessus)

    def rond(self, centre, dim, mat, arrondi=0.12, rz=0.0, ry=0.0, rx=0.0, detail=True):
        """Boîte aux arêtes arrondies."""
        if LEGER and detail and max(dim) < 0.7:
            return
        bm = bmesh.new()
        bmesh.ops.create_cube(bm, size=1)
        bmesh.ops.transform(bm, matrix=Matrix.Diagonal((*dim, 1)), verts=bm.verts)
        bmesh.ops.bevel(bm, geom=bm.edges[:], offset=min(arrondi, min(dim) * 0.49), segments=1 if LEGER else 2 if max(dim) < 1.6 else 3, profile=0.5, affect='EDGES')
        tour = Matrix.Rotation(rz, 4, 'Z') @ Matrix.Rotation(ry, 4, 'Y') @ Matrix.Rotation(rx, 4, 'X')
        self._fusionner(bm, mat, Matrix.Translation(centre) @ tour)

    def boule(self, centre, r, mat, echelle=(1, 1, 1), rz=0.0, ry=0.0, cotes=14):
        cotes = max(6, cotes // 2) if LEGER else cotes
        bm = bmesh.new()
        bmesh.ops.create_uvsphere(bm, u_segments=cotes, v_segments=max(4, cotes // 2 + 1), radius=r)
        tour = Matrix.Rotation(rz, 4, 'Z') @ Matrix.Rotation(ry, 4, 'Y')
        self._fusionner(bm, mat, Matrix.Translation(centre) @ tour @ Matrix.Diagonal((*echelle, 1)))

    def tore(self, centre, R, r, mat, axe=(0, 0, 1), cotes=20, fins=8, mat2=None):
        """Anneau. mat2 : une part sur deux d'une autre couleur (bouée de sauvetage)."""
        if LEGER:
            cotes, fins = cotes // 2, 4
        bm = bmesh.new()
        pts = [[bm.verts.new(((R + r * math.cos(v * math.tau / fins)) * math.cos(u * math.tau / cotes),
                              (R + r * math.cos(v * math.tau / fins)) * math.sin(u * math.tau / cotes),
                              r * math.sin(v * math.tau / fins))) for v in range(fins)] for u in range(cotes)]
        parts = [[], []]
        for u in range(cotes):
            for v in range(fins):
                q = (pts[u][v], pts[(u + 1) % cotes][v], pts[(u + 1) % cotes][(v + 1) % fins], pts[u][(v + 1) % fins])
                parts[(u * 8 // cotes) % 2].append(bm.faces.new(q))
        bm.normal_update()
        for k, faces in enumerate(parts):
            for f in faces:
                f.material_index = self.noms.index(mat2 if mat2 and k else mat)
        tmp = bpy.data.meshes.new('tmp')
        bm.to_mesh(tmp)
        bm.free()
        tmp.transform(Matrix.Translation(centre) @ Vector(axe).to_track_quat('Z', 'Y').to_matrix().to_4x4())
        if self.repere:
            tmp.transform(self.repere)
        self.bm.from_mesh(tmp)
        bpy.data.meshes.remove(tmp)

    def revolution(self, profil, mats, cotes=28, ecrase=1.0):
        """Volume tourné autour de l'axe X : profil = [(x, rayon, z du centre)], mats = un matériau par tranche."""
        cotes = cotes // 2 if LEGER else cotes
        sommets = [(x, r * math.cos(k * math.tau / cotes), zc + ecrase * r * math.sin(k * math.tau / cotes))
                   for x, r, zc in profil for k in range(cotes)]
        faces, ms = [], []
        for i in range(len(profil) - 1):
            for k in range(cotes):
                k2 = (k + 1) % cotes
                faces.append((i * cotes + k, (i + 1) * cotes + k, (i + 1) * cotes + k2, i * cotes + k2))
                m = mats[i]
                ms.append(m(k / cotes) if callable(m) else m)
        self.maillage(sommets, faces, ms)

    def finir_piece(self, parent, origine_parent=(0, 0, 0)):
        ob = self.terminer(parent)
        ob.location = self.origine - Vector(origine_parent)
        ob.data.name = 'forme_' + self.nom  # jamais le même nom que l'objet (voir Flotte3D.js)
        return ob


# ---------------------------------------------------------------- Éléments


def liston(p, coque, mat='creme', r=0.2, x0=-0.497, x1=0.499, n=None, dz=0.05):
    """Le gros bourrelet clair qui borde le pont : il dessine la silhouette du navire."""
    n = n or (18 if LEGER else 54)
    for cote in (1, -1):
        prec = None
        for i in range(n + 1):
            x = (x0 + (x1 - x0) * i / n) * coque.L
            q = Vector((x, cote * coque.demi_pont(x), coque.z_pont(x) + dz))
            if prec:
                p.tube(prec, q, r, mat, cotes=8)
            prec = q
    x = x0 * coque.L
    b = coque.demi_pont(x)
    p.tube((x, -b, coque.z_pont(x) + dz), (x, b, coque.z_pont(x) + dz), r, mat, cotes=8)
    for c in (1, -1):
        p.boule((x, c * b, coque.z_pont(x) + dz), r * 1.05, mat, cotes=8)
    p.boule((x1 * coque.L, 0, coque.z_pont(x1 * coque.L) + dz), r * 1.5, mat, cotes=10)


def bordure(p, contour, z, mat='creme', r=0.11):
    """Même bourrelet autour d'un étage."""
    if LEGER:
        return
    for a, b in zip(contour, contour[1:] + contour[:1]):
        p.tube((*a, z), (*b, z), r, mat, cotes=6)


def hublots(p, coque, xs, z, r=0.27, cadre='creme'):
    for x in xs:
        for cote in (1, -1):
            y = coque.bord(x, z)
            pente = (coque.bord(x + 0.2, z) - coque.bord(x - 0.2, z)) / 0.4
            nx, ny = -pente, 1
            d = math.hypot(nx, ny)
            nx, ny = nx / d, ny / d * cote
            c = Vector((x, cote * y, z))
            axe = Vector((nx, ny, 0))
            p.tube(c - axe * 0.05, c + axe * 0.05, r * 0.95, 'vitre', cotes=14)
            p.tore(c + axe * 0.05, r, r * 0.27, cadre, axe, cotes=16, fins=6)


def vitres(p, cx, a, b, z, h, angles, l=0.7, cy=0.0, n=3.6, cadre='marine', penche=0.0):
    """Grandes fenêtres posées sur un étage de contour `bulle`. angles en degrés, 0 = vers la proue."""
    f = lambda v: math.copysign(abs(v) ** (2 / n), v)
    for deg in angles:
        t = math.radians(deg)
        pt = lambda u: Vector((cx + a * f(math.cos(u)), cy + b * f(math.sin(u)), z))
        q, tangente = pt(t), pt(t + 0.02) - pt(t - 0.02)
        rz = math.atan2(tangente.y, tangente.x) - math.pi / 2
        axe = Vector((math.cos(rz), math.sin(rz), 0))
        p.rond(q, (0.16, l + 0.2, h + 0.2), cadre, 0.08, rz=rz, detail=False)
        p.rond(q + axe * 0.05, (0.14, l, h), 'vitre', 0.07, rz=rz, detail=False)
        if not LEGER:  # le reflet dessiné, comme dans un dessin animé
            cote = Vector((-axe.y, axe.x, 0))
            p.rond(q + axe * 0.12 + cote * l * 0.2 + Vector((0, 0, h * 0.12)), (0.02, l * 0.13, h * 0.6), 'ciel', 0.01, rz=rz, rx=-0.35)


def bouee(p, centre, axe, R=0.42):
    p.tore(centre, R, R * 0.33, 'creme', axe, cotes=24, fins=8, mat2='rose')


def ancre(p, coque, x, z, e=1.0, mat='creme'):
    for cote in (1, -1):
        y = cote * (coque.bord(x, z) + 0.12)
        p.tube((x, y, z - 0.45 * e), (x, y, z + 0.5 * e), 0.09 * e, mat, cotes=8)
        p.tube((x - 0.28 * e, y, z + 0.32 * e), (x + 0.28 * e, y, z + 0.32 * e), 0.07 * e, mat, cotes=8)
        p.tore((x, y, z + 0.6 * e), 0.13 * e, 0.045 * e, mat, (0, 1, 0), cotes=12, fins=6)
        for k in range(5):  # les pattes, en arc de cercle
            a0, a1 = (math.radians(205 + 26 * j) for j in (k, k + 1))
            q = lambda a: (x + 0.48 * e * math.cos(a), y, z + 0.02 * e + 0.48 * e * math.sin(a))
            p.tube(q(a0), q(a1), 0.085 * e, mat, cotes=8)


def cheminee(p, x, y, z0, z1, r=1.0, penche=0.35, mat='creme', bande='rose'):
    """Grosse cheminée penchée vers l'arrière, avec sa bande de couleur."""
    axe = Vector((-penche, 0, z1 - z0))
    q = lambda h: Vector((x, y, z0)) + axe * h
    p.tube(q(0), q(1), r, mat, r2=r * 0.9, cotes=24)
    p.tube(q(0.52), q(0.74), r * 0.98, bande, r2=r * 0.96, cotes=24)
    p.tube(q(0.9), q(1.02), r * 1.04, 'nuit', r2=r * 1.02, cotes=24)
    p.tore(q(1.02), r * 0.9, r * 0.15, 'nuit', axe, cotes=24)
    p.tube(q(1.0), q(1.03), r * 0.8, 'nuit', cotes=20)
    p.tore(q(0.02), r * 1.02, r * 0.12, mat, axe, cotes=24)


def tourelle(nom, mats, racine, x, z, sens=1, tubes=2, e=1.0, y=0.0, longueur=2.5, mat='creme', toit='marine'):
    """Tourelle ronde (Tourelle_X), et ses canons à part (Canon_X) : ils se lèvent et reculent au tir."""
    p = Forme(nom, mats, (x, y, z))
    p.tube((x, y, z - 0.1), (x, y, z + 0.22 * e), 1.12 * e, toit, cotes=26)
    corps = bulle(x - sens * 0.12 * e, 1.3 * e, 1.12 * e, y, n=3.0)
    p.bloc(corps, z + 0.18 * e, z + 1.18 * e, mat, haut=(0.88, 0.9), glisse=-sens * 0.08 * e, arrondi=0.34 * e)
    p.boule((x - sens * 0.3 * e, y, z + 1.08 * e), 0.44 * e, toit, (1, 1, 0.62))
    for c in (1, -1):
        p.boule((x - sens * 0.2 * e, y + c * 1.05 * e, z + 0.68 * e), 0.17 * e, toit, (1, 0.6, 1), cotes=10)
    ob = p.finir_piece(racine)

    axe = (x + sens * 0.75 * e, y, z + 0.66 * e)
    c = Forme(nom.replace('Tourelle', 'Canon'), mats, axe)
    for i in range(tubes):
        yy = y + (i - (tubes - 1) / 2) * 0.86 * e
        q = lambda d: (axe[0] + sens * d * e, yy, axe[2] + 0.05 * d * e)
        c.boule(q(0.1), 0.36 * e, toit, cotes=12)
        c.tube(q(0), q(longueur * 0.45), 0.27 * e, 'acier', r2=0.24 * e, cotes=16)
        c.tube(q(longueur * 0.42), q(longueur), 0.21 * e, 'acier', r2=0.19 * e, cotes=16)
        c.tube(q(longueur - 0.42), q(longueur + 0.02), 0.27 * e, 'rose', r2=0.29 * e, cotes=16)
        c.tube(q(longueur), q(longueur + 0.03), 0.19 * e, 'nuit', cotes=14)
    return [ob, c.finir_piece(ob, (x, y, z))]


def radar(nom, mats, racine, x, y, z, e=1.0):
    """Une petite parabole qui tourne."""
    if LEGER:
        return []
    p = Forme(nom, mats, (x, y, z))
    p.tube((x, y, z - 0.1), (x, y, z + 0.35 * e), 0.09 * e, 'acier', cotes=8)
    for i, (r, d) in enumerate(((0.62, 0.0), (0.5, 0.09), (0.3, 0.15))):
        p.tube((x + (0.1 - d) * e, y, z + 0.62 * e), (x + (0.2 - d) * e, y, z + 0.62 * e), r * 0.86 * e, 'creme', r2=r * e, cotes=20)
    p.tore((x + 0.2 * e, y, z + 0.62 * e), 0.62 * e, 0.06 * e, 'rose', (1, 0, 0), cotes=22, fins=6)
    p.tube((x + 0.1 * e, y, z + 0.62 * e), (x + 0.55 * e, y, z + 0.62 * e), 0.05 * e, 'acier', cotes=6)
    p.boule((x + 0.58 * e, y, z + 0.62 * e), 0.11 * e, 'rose', cotes=10)
    return [p.finir_piece(racine)]


def drapeau(nom, mats, racine, x, y, z, e=1.0, mat='rose'):
    """Fanion ondulé, accroché en haut d'un mât. L'origine est sur le mât : il tourne autour."""
    p = Forme(nom, mats, (x, y, z))
    n, m = (4, 1) if LEGER else (12, 3)
    sommets, faces, ms = [], [], []
    for face in (0.035, -0.035):
        for i in range(n + 1):
            u = i / n
            for j in range(m + 1):
                v = (j / m - 0.5) * (1 - 0.55 * u)
                sommets.append((x - 1.7 * u * e, y + (0.2 * math.sin(u * 7) * u + face) * e, z + (-0.5 + v) * e))
    for f in range(2):
        for i in range(n):
            for j in range(m):
                a = f * (n + 1) * (m + 1) + i * (m + 1) + j
                faces.append((a, a + 1, a + m + 2, a + m + 1))
                ms.append('creme' if i in (4, 5) and not LEGER else mat)
    p.maillage(sommets, faces, ms)
    return [p.finir_piece(racine)]


def marin(nom, mats, racine, x, y, z, rz=0.0, e=1.0, salut=False, objet=True, piece=None):
    """Un matelot : marinière, bachi à pompon rose. Il sautille et salue (voir Flotte3D.js)."""
    if LEGER:
        return []
    p = piece or Forme(nom, mats, (x, y, z))
    avant = p.repere
    p.repere = Matrix.Translation((x, y, z)) @ Matrix.Rotation(rz, 4, 'Z') @ Matrix.Scale(e, 4)
    for c in (1, -1):
        p.tube((0, c * 0.13, 0), (0, c * 0.12, 0.42), 0.12, 'marine', cotes=10)
        p.boule((0.05, c * 0.13, 0.05), 0.13, 'nuit', (1.4, 1, 0.7), cotes=10)
        haut = salut and c == 1
        main = (0.12, c * 0.52, 1.28) if haut else (0.08, c * 0.40, 0.52)
        p.tube((0, c * 0.23, 0.86), main, 0.085, 'creme', cotes=8)
        p.boule(main, 0.11, 'peau', cotes=8)
    p.boule((0, 0, 0.66), 0.29, 'creme', (0.9, 1, 1.12))
    for h in (0.52, 0.68, 0.84):
        r = 0.29 * math.sqrt(max(0.05, 1 - ((h - 0.66) / 0.325) ** 2))
        p.tore((0, 0, h), r * 0.95, 0.03, 'marine', cotes=16, fins=6)
    p.boule((0, 0, 1.24), 0.32, 'peau')
    for c in (1, -1):
        p.boule((0.29, c * 0.12, 1.27), 0.05, 'nuit', (0.6, 1, 1.4), cotes=8)
        p.boule((0.24, c * 0.2, 1.17), 0.06, 'corail', (0.5, 1, 0.7), cotes=8)
    p.boule((0.33, 0, 1.2), 0.05, 'peau', cotes=8)
    p.tube((-0.03, 0, 1.38), (-0.04, 0, 1.5), 0.31, 'marine', r2=0.32, cotes=18)
    p.tube((-0.04, 0, 1.48), (-0.05, 0, 1.6), 0.35, 'creme', r2=0.31, cotes=18)
    p.boule((-0.05, 0, 1.65), 0.1, 'rose', cotes=10)
    p.repere = avant
    return [p.finir_piece(racine)] if objet else []


def caisson(p, x, y, z, d=0.7, rz=0.0, mat='miel'):
    p.rond((x, y, z + d / 2), (d, d, d), mat, 0.06, rz=rz, detail=False)
    if not LEGER:
        for h in (0.14, 0.86):
            p.rond((x, y, z + d * h), (d * 1.05, d * 1.05, d * 0.14), 'brun', 0.03, rz=rz)


def tonneau(p, x, y, z, r=0.32, h=0.8, mat='rose'):
    p.tube((x, y, z), (x, y, z + h), r, mat, cotes=16)
    for k in (0.12, 0.5, 0.88):
        p.tore((x, y, z + h * k), r, 0.05, 'creme', cotes=16, fins=6)


def cordage(p, x, y, z, R=0.42):
    for i in range(3):
        p.tore((x, y, z + 0.08 + i * 0.13), R - i * 0.05, 0.08, 'miel', cotes=18, fins=6)


def bollards(p, coque, xs):
    for x in xs:
        for cote in (1, -1):
            y, z = cote * (coque.demi_pont(x) - 0.55), coque.z_pont(x)
            for d in (0, 0.45):
                p.tube((x + d, y, z), (x + d, y, z + 0.32), 0.13, 'nuit', cotes=10)
                p.boule((x + d, y, z + 0.34), 0.17, 'nuit', (1, 1, 0.6), cotes=10)


def rambarde(p, coque, x0, x1, pas=1.1, h=0.62):
    """Garde-corps à gros montants ronds."""
    if LEGER:
        return
    n = max(1, round((x1 - x0) / pas))
    for cote in (1, -1):
        prec = None
        for i in range(n + 1):
            x = x0 + (x1 - x0) * i / n
            q = Vector((x, cote * (coque.demi_pont(x) - 0.02), coque.z_pont(x) + 0.1))
            haut = q + Vector((0, 0, h))
            p.tube(q, haut, 0.05, 'creme', cotes=6)
            p.boule(haut, 0.075, 'creme', cotes=8)
            if prec:
                p.tube(prec, haut, 0.04, 'creme', cotes=6)
            prec = haut


def canot(p, x, y, z, l=1.9):
    """Chaloupe rose sur ses bossoirs."""
    p.boule((x, y, z + 0.5), 0.5, 'rose', (l * 1.05, 0.95, 0.75))
    p.bloc(bulle(x, l * 0.5, 0.42, y, n=2.4), z + 0.42, z + 0.66, 'creme', arrondi=0.1)
    for d in (-0.32, 0.32):
        p.rond((x + d * l, y, z + 0.14), (0.14, 0.7, 0.28), 'marine', 0.05)


def avion(p, x, y, z, rz=0.0, e=1.0, helice=True, fin=10):
    """Avion dodu : gros nez rose, ailes rondes. fin : nombre de côtés (moins sur le pont du porte-avions)."""
    avant = p.repere
    p.repere = Matrix.Translation((x, y, z)) @ Matrix.Rotation(rz, 4, 'Z') @ Matrix.Scale(e, 4)
    p.boule((0, 0, 0.62), 0.42, 'bleu', (2.5, 1, 1.02), cotes=fin + 2)
    p.boule((0.82, 0, 0.62), 0.36, 'rose', (0.95, 1, 1), cotes=fin)
    p.boule((0.12, 0, 0.92), 0.3, 'vitre', (1.5, 0.82, 0.8), cotes=fin)
    p.rond((0.1, 0, 0.55), (0.85, 3.3, 0.13), 'bleu', 0.06, detail=False)
    for c in (1, -1):
        p.boule((0.1, c * 1.62, 0.55), 0.42, 'bleu', (1, 0.55, 0.16), cotes=fin - 2)
        p.tube((0.1, c * 1.15, 0.6), (0.1, c * 1.15, 0.64), 0.29, 'creme', cotes=16)
        p.tube((0.1, c * 1.15, 0.62), (0.1, c * 1.15, 0.65), 0.14, 'rose', cotes=12)
        p.tube((0.35, c * 0.42, 0.14), (0.3, c * 0.38, 0.5), 0.05, 'acier', cotes=6)
        p.tube((0.35, c * 0.5, 0.15), (0.35, c * 0.36, 0.15), 0.16, 'nuit', cotes=12)
    p.rond((-0.92, 0, 0.7), (0.42, 1.2, 0.1), 'bleu', 0.05, detail=False)
    p.rond((-0.96, 0, 1.0), (0.42, 0.1, 0.6), 'rose', 0.05, ry=-0.3, detail=False)
    if helice:
        p.boule((1.18, 0, 0.62), 0.12, 'creme', cotes=10)
        p.rond((1.17, 0, 0.62), (0.05, 0.14, 1.15), 'nuit', 0.03)
    p.repere = avant


def socle_navire(nom):
    bpy.ops.wm.read_factory_settings(use_empty=True)
    racine = bpy.data.objects.new(nom, None)
    bpy.context.scene.collection.objects.link(racine)
    return palette(), racine


# ---------------------------------------------------------------- Les navires


def cuirasse():
    M, R = socle_navire('Cuirasse')
    c, P = Forme('Coque', M), 1.95
    k = Coque(37, 7.3, P, -1.3, elan=1.15, tonture=1.75)
    k.construire(c, bandes=['rose', 'rose', 'rose', 'creme', 'marine', 'marine', 'marine'])
    liston(c, k)
    hublots(c, k, [-12 + i * 2.15 for i in range(11)], 1.12)
    ancre(c, k, 14.2, 2.0, 1.25)
    bollards(c, k, (-15.6, -7.3, 13.4))
    rambarde(c, k, -17.4, -6.2)
    rambarde(c, k, 11.8, 17.2)

    c.bloc(bulle(-0.4, 6.3, 2.65), P - 0.1, P + 1.3, 'creme', dessus='ciel')
    bordure(c, bulle(-0.4, 6.2, 2.55), P + 1.3, 'ciel')
    vitres(c, -0.4, 6.3, 2.65, P + 0.72, 0.42, [66, 78, 90, 102, 114, 142, -66, -78, -90, -102, -114, -142], 0.62)
    c.bloc(bulle(0.9, 4.0, 2.0), P + 1.3, P + 2.55, 'creme', dessus='ciel')
    c.bloc(bulle(2.6, 2.1, 1.85), P + 2.5, P + 4.35, 'creme')
    vitres(c, 2.6, 2.1, 1.85, P + 3.55, 0.85, [0, 24, 47, 72, 100, -24, -47, -72, -100], 0.78)
    c.bloc(bulle(2.6, 2.45, 2.2), P + 4.3, P + 4.75, 'marine', arrondi=0.2)
    c.bloc(bulle(2.4, 1.15, 1.1), P + 4.7, P + 5.7, 'creme', haut=(0.9, 0.9))
    c.tube((2.4, -1.5, P + 5.3), (2.4, 1.5, P + 5.3), 0.26, 'marine', cotes=14)  # télémètre : deux gros yeux
    for s in (1, -1):
        c.tube((2.35, s * 1.42, P + 5.3), (2.8, s * 1.42, P + 5.3), 0.36, 'marine', cotes=16)
        c.tube((2.78, s * 1.42, P + 5.3), (2.84, s * 1.42, P + 5.3), 0.28, 'vitre', cotes=16)
        c.rond((3.1, s * 2.3, P + 2.75), (1.4, 0.95, 0.16), 'marine', 0.07, detail=False)  # ailerons de passerelle
        c.tube((3.1, s * 2.5, P + 2.8), (3.1, s * 2.5, P + 3.25), 0.09, 'marine', cotes=8)
        c.tube((2.95, s * 2.5, P + 3.45), (3.35, s * 2.5, P + 3.45), 0.3, 'marine', cotes=14)
        c.tube((3.33, s * 2.5, P + 3.45), (3.4, s * 2.5, P + 3.45), 0.25, 'jaune', cotes=14)
        bouee(c, (4.6, s * 2.42, P + 0.75), (0.35, s, 0), 0.42)
        canot(c, -3.4, s * 1.95, P + 1.3)
        c.tube((4.9, s * 0.9, P + 1.3), (4.9, s * 0.9, P + 1.75), 0.2, 'marine', cotes=10)
    cheminee(c, -0.7, 0, P + 2.4, P + 6.0, 1.05)
    cheminee(c, -3.3, 0, P + 1.3, P + 5.0, 0.95)
    c.tube((1.1, 0, P + 4.6), (1.0, 0, P + 8.6), 0.14, 'marine', r2=0.09, cotes=10)
    c.tube((1.05, 0, P + 6.4), (1.05, 0, P + 6.8), 0.5, 'creme', r2=0.6, cotes=16)
    c.tube((1.05, -0.9, P + 7.7), (1.05, 0.9, P + 7.7), 0.07, 'marine', cotes=8)
    c.boule((1.0, 0, P + 8.65), 0.16, 'jaune', cotes=10)
    c.tube((-17.6, 0, P), (-18.0, 0, P + 2.6), 0.09, 'creme', cotes=8)
    caisson(c, -6.4 - 1.2, 1.7, P, 0.8, 0.3)
    caisson(c, -7.6, 1.6, P + 0.8, 0.6, 0.7)
    tonneau(c, -7.5, -1.7, P)
    tonneau(c, -8.2, -2.0, P, mat='bleu')
    cordage(c, -14.6, 1.0, P)
    cordage(c, 14.7, -0.9, k.z_pont(14.7))
    objets = []
    for nom, x, h, sens in (('Tourelle_A', 10.9, 0.25, 1), ('Tourelle_B', 7.35, 1.35, 1), ('Tourelle_C', -11.0, 0.3, -1)):
        z = (k.z_pont(x) if h < 1 else P)
        c.tube((x, 0, P - 0.1), (x, 0, z + h), 1.55, 'marine', cotes=26)
        objets += tourelle(nom, M, R, x, z + h, sens, 2, 1.32)
    objets += radar('Radar_1', M, R, -4.9, 0, P + 1.75, 0.95)
    c.tube((-4.9, 0, P + 1.2), (-4.9, 0, P + 1.75), 0.35, 'marine', cotes=12)
    objets += drapeau('Drapeau_1', M, R, -17.98, 0, P + 2.6, 1.05)
    objets += marin('Marin_1', M, R, 14.2, 0.9, k.z_pont(14.2), 0.4, salut=True)
    objets += marin('Marin_2', M, R, -15.2, -1.0, P, 2.6)
    objets += marin('Marin_3', M, R, 4.95, 0, P + 1.3, 0)
    decorer(c, k, P, M, R, objets)
    return 'cuirasse', R, [c.finir_piece(R)] + objets


def porte_avions():
    M, R = socle_navire('PorteAvions')
    c, P, V = Forme('Coque', M), 2.0, 3.7
    k = Coque(45.5, 7.4, P, -1.4, elan=1.1, tonture=1.25)
    k.construire(c, mat_pont='ciel', bandes=['rose', 'rose', 'rose', 'creme', 'ardoise', 'ardoise', 'ardoise'])
    liston(c, k, r=0.17)
    hublots(c, k, [-16 + i * 2.6 for i in range(12)], 1.15)
    ancre(c, k, 18.6, 1.9, 1.25)
    c.bloc(bulle(-1.5, 19.2, 2.9, n=6), P - 0.1, V - 0.2, 'creme')
    for s in (1, -1):
        for i in range(9):  # grandes portes du hangar
            c.rond((-16.5 + i * 3.9, s * 2.9, 2.8), (2.3, 0.2, 1.0), 'marine' if i % 3 else 'rose', 0.09, detail=False)
        for i in range(12):
            x = -19 + i * 3.4
            c.tube((x, s * min(3.0, k.demi_pont(x) * 0.95), P), (x, s * 3.6, V - 0.4), 0.13, 'ardoise', cotes=8)
    contour = [(24.0, 0), (23.8, 1.5), (23.1, 2.5), (20, 3.35), (14, 3.95), (8, 4.3), (-9, 4.3), (-16, 4.05), (-21.6, 3.7), (-23.0, 3.1), (-23.6, 2.0)]
    contour = contour + [(x, -y) for x, y in reversed(contour[1:])]
    c.bloc(contour, V - 0.55, V, 'creme', arrondi=0.16, dessus='ardoise')
    h = V + 0.012
    for i in range(12):
        c.boite((-20 + i * 3.4, 0, h), (1.9, 0.26, 0.03), 'creme')
    for s in (1, -1):
        c.boite((-1.5, s * 2.75, h), (37, 0.15, 0.03), 'creme')
        for i in range(3):
            c.boite((-22.2, s * (0.6 + i * 0.85), h), (1.5, 0.42, 0.03), 'creme')
    c.tube((16.6, 0, h - 0.02), (16.6, 0, h + 0.02), 1.75, 'creme', cotes=36)  # rond d'envol
    c.tube((16.6, 0, h), (16.6, 0, h + 0.03), 1.42, 'ardoise', cotes=36)
    c.boite((16.6, 0, h + 0.03), (1.7, 0.36, 0.03), 'rose')
    for x in (15.9, 17.3):
        c.boite((x, 0, h + 0.03), (0.36, 1.5, 0.03), 'rose')
    for i in range(4):  # brins d'arrêt
        c.tube((-19.5 + i * 1.3, -2.6, V + 0.05), (-19.5 + i * 1.3, 2.6, V + 0.05), 0.05, 'jaune', cotes=6)

    T = -3.35  # l'îlot, à tribord
    c.bloc(bulle(2.6, 4.0, 1.05, T), V - 0.1, V + 1.5, 'creme', dessus='ciel')
    vitres(c, 2.6, 4.0, 1.05, V + 0.85, 0.5, [60, 78, 102, 120, -60, -78, -102, -120], 0.7, cy=T)
    c.bloc(bulle(4.0, 2.0, 1.25, T), V + 1.45, V + 3.2, 'creme')
    vitres(c, 4.0, 2.0, 1.25, V + 2.45, 0.85, [0, 26, 52, 80, 108, -26, -52, -80, -108], 0.66, cy=T)
    c.bloc(bulle(4.0, 2.3, 1.55, T), V + 3.15, V + 3.6, 'marine', arrondi=0.2)
    cheminee(c, 0.9, T, V + 1.4, V + 4.7, 0.92)
    c.tube((3.4, T, V + 3.5), (3.3, T, V + 7.0), 0.14, 'marine', r2=0.09, cotes=10)
    c.tube((3.33, T - 1.0, V + 5.9), (3.33, T + 1.0, V + 5.9), 0.07, 'marine', cotes=8)
    c.tube((4.9, T, V + 3.5), (4.9, T, V + 4.0), 0.3, 'creme', cotes=12)
    bouee(c, (-0.3, T + 1.12, V + 0.8), (0, 1, 0), 0.4)
    bouee(c, (5.2, T - 1.12, V + 0.8), (0, -1, 0), 0.4)
    for x, y, rz in ((-15.6, 2.3, 0.5), (-12.6, 2.3, 0.5), (-9.6, 2.3, 0.5), (-13.6, -2.2, -0.5), (-10.4, -2.2, -0.5), (6.5, 0.6, 0.0)):
        avion(c, x, y, V, rz, 0.92)
    caisson(c, -2.4, T + 0.2, V, 0.8, 0.2)
    caisson(c, -3.4, T, V, 0.65, 0.6, 'rose')
    tonneau(c, -4.3, T + 0.1, V, mat='jaune')
    for s in (1, -1):  # galeries sous le pont d'envol
        for x in (-12.5, 11.5):
            c.rond((x, s * 4.25, V - 0.75), (2.4, 1.1, 0.2), 'marine', 0.08, detail=False)
    c.tube((-23.0, 0, V), (-23.4, 0, V + 2.2), 0.09, 'creme', cotes=8)
    objets = []
    objets += tourelle('Tourelle_1', M, R, 8.7, V + 0.05, 1, 2, 0.78, T + 0.25)
    objets += tourelle('Tourelle_2', M, R, -6.6, V + 0.05, -1, 2, 0.78, T + 0.25)
    objets += radar('Radar_1', M, R, 4.9, T, V + 4.0, 1.0)
    objets += drapeau('Drapeau_1', M, R, -23.38, 0, V + 2.2, 1.0)
    objets += drapeau('Drapeau_2', M, R, 3.3, T, V + 7.0, 0.8, 'corail')
    objets += marin('Marin_1', M, R, 10.2, 1.7, V, 3.4, salut=True)
    objets += marin('Marin_2', M, R, -6.4, 1.0, V, 1.2)
    objets += marin('Marin_3', M, R, 20.8, -1.2, V, 0.3, salut=True)
    decorer(c, k, P, M, R, objets)
    return 'porte-avions', R, [c.finir_piece(R)] + objets


def croiseur():
    M, R = socle_navire('Croiseur')
    c, P = Forme('Coque', M), 1.75
    k = Coque(27.6, 5.6, P, -1.1, elan=1.3, tonture=1.75)
    k.construire(c, bandes=['rose', 'rose', 'rose', 'marine', 'creme', 'creme', 'creme'])
    liston(c, k, 'bleu')
    hublots(c, k, [-9 + i * 1.95 for i in range(9)], 1.02, 0.25, 'bleu')
    ancre(c, k, 10.4, 1.8, 1.05, 'marine')
    bollards(c, k, (-11.6, 9.6))
    rambarde(c, k, -12.9, -5.4)
    rambarde(c, k, 8.4, 12.8)
    c.bloc(bulle(-0.4, 4.5, 2.05), P - 0.1, P + 1.15, 'bleu', dessus='ciel')
    vitres(c, -0.4, 4.5, 2.05, P + 0.62, 0.4, [70, 90, 110, 135, -70, -90, -110, -135], 0.58, cadre='creme')
    c.bloc(bulle(1.7, 1.9, 1.6), P + 1.1, P + 2.95, 'creme')
    vitres(c, 1.7, 1.9, 1.6, P + 2.15, 0.85, [0, 26, 50, 78, 106, -26, -50, -78, -106], 0.7)
    c.bloc(bulle(1.7, 2.2, 1.95), P + 2.9, P + 3.3, 'marine', arrondi=0.18)
    c.bloc(bulle(1.6, 0.85, 0.85), P + 3.25, P + 4.0, 'creme', haut=(0.9, 0.9))
    for s in (1, -1):
        c.tube((1.7, s * 0.9, P + 3.7), (2.3, s * 0.9, P + 3.7), 0.27, 'marine', cotes=14)
        c.tube((2.28, s * 0.9, P + 3.7), (2.34, s * 0.9, P + 3.7), 0.21, 'vitre', cotes=14)
        bouee(c, (3.4, s * 1.83, P + 0.62), (0.4, s, 0), 0.38)
        canot(c, -3.0, s * 1.25, P + 1.15, 1.6)
    cheminee(c, -1.4, 0, P + 1.1, P + 4.5, 0.92, bande='rose')
    c.tube((0.4, 0, P + 3.2), (0.3, 0, P + 6.6), 0.12, 'marine', r2=0.08, cotes=10)
    c.tube((0.35, -0.8, P + 5.6), (0.35, 0.8, P + 5.6), 0.06, 'marine', cotes=8)
    c.boule((0.3, 0, P + 6.65), 0.14, 'jaune', cotes=10)
    c.tube((-13.0, 0, P), (-13.35, 0, P + 2.2), 0.08, 'marine', cotes=8)
    c.tube((-10.6, 0, P), (-10.6, 0, P + 0.45), 0.7, 'marine', cotes=18)  # catapulte et hydravion
    avion(c, -10.6, 0, P + 0.45, math.pi - 0.25, 0.85)
    caisson(c, -4.95 - 0.5, 1.2, P, 0.65, 0.3)
    tonneau(c, -5.6, -1.25, P, 0.27, 0.66)
    cordage(c, 10.6, -0.7, k.z_pont(10.6), 0.36)
    c.tube((-3.9, 0, P + 1.0), (-3.9, 0, P + 1.75), 0.28, 'marine', cotes=12)
    objets = []
    for nom, x, h, sens in (('Tourelle_A', 8.0, 0.2, 1), ('Tourelle_B', 5.1, 1.0, 1), ('Tourelle_C', -7.4, 0.25, -1)):
        z = k.z_pont(x) if h < 0.9 else P
        c.tube((x, 0, P - 0.1), (x, 0, z + h), 1.12, 'marine', cotes=24)
        objets += tourelle(nom, M, R, x, z + h, sens, 2, 0.98)
    objets += radar('Radar_1', M, R, -3.9, 0, P + 1.75, 0.8)
    objets += drapeau('Drapeau_1', M, R, -13.33, 0, P + 2.2, 0.95)
    objets += marin('Marin_1', M, R, 11.3, 0.4, k.z_pont(11.3), 0.2, salut=True)
    objets += marin('Marin_2', M, R, -9.0, -1.4, P, -1.2)
    decorer(c, k, P, M, R, objets)
    return 'croiseur', R, [c.finir_piece(R)] + objets


def torpilleur():
    M, R = socle_navire('Torpilleur')
    c, P = Forme('Coque', M), 1.35
    k = Coque(17.8, 4.3, P, -0.9, elan=1.2, tonture=1.55)
    k.construire(c, bandes=['rose', 'rose', 'rose', 'creme', 'bleu', 'bleu', 'bleu'])
    liston(c, k, r=0.18)
    hublots(c, k, [-4.6 + i * 1.7 for i in range(6)], 0.82, 0.22)
    ancre(c, k, 6.3, 1.45, 0.85)
    bollards(c, k, (-7.4, 5.4))
    rambarde(c, k, -8.3, -2.6, 0.95, 0.55)
    c.bloc(bulle(0.4, 2.7, 1.45), P - 0.1, P + 1.0, 'creme', dessus='ciel')
    vitres(c, 0.4, 2.7, 1.45, P + 0.55, 0.36, [84, 112, -84, -112], 0.55, cadre='bleu')
    c.bloc(bulle(1.4, 1.45, 1.3), P + 0.95, P + 2.65, 'creme')
    vitres(c, 1.4, 1.45, 1.3, P + 1.9, 0.82, [0, 38, 64, 100, -38, -64, -100], 0.6, cadre='bleu')
    c.bloc(bulle(1.4, 1.72, 1.6), P + 2.6, P + 3.0, 'rose', arrondi=0.18)
    c.tube((2.2, 0, P + 2.95), (2.2, 0, P + 3.2), 0.12, 'marine', cotes=8)
    c.tube((2.05, 0, P + 3.4), (2.45, 0, P + 3.4), 0.3, 'marine', cotes=14)
    c.tube((2.43, 0, P + 3.4), (2.5, 0, P + 3.4), 0.25, 'jaune', cotes=14)
    cheminee(c, -1.1, 0, P + 0.95, P + 3.5, 0.72, 0.3)
    c.tube((0.6, 0, P + 2.9), (0.5, 0, P + 5.4), 0.1, 'marine', r2=0.07, cotes=10)
    c.tube((0.53, -0.6, P + 4.6), (0.53, 0.6, P + 4.6), 0.05, 'marine', cotes=8)
    c.tube((-8.3, 0, P), (-8.55, 0, P + 1.7), 0.07, 'creme', cotes=8)
    for s in (1, -1):
        bouee(c, (1.9, s * 1.47, P + 0.55), (0.2, s, 0), 0.33)
        for i in range(3):  # grenades sous-marines
            c.tube((-7.4 + i * 0.7, s * 0.35, P + 0.3), (-7.4 + i * 0.7, s * 1.0, P + 0.3), 0.28, 'rose' if i % 2 else 'marine', cotes=14)
    cordage(c, 5.9, 0, k.z_pont(5.9) + 0.0, 0.32)
    objets = tourelle('Tourelle_A', M, R, 4.2, k.z_pont(4.2) + 0.12, 1, 1, 0.92)
    t = Forme('Tourelle_T', M, (-3.9, 0, P + 0.2))  # lance-torpilles tournant
    t.tube((-3.9, 0, P), (-3.9, 0, P + 0.4), 0.75, 'marine', cotes=20)
    for y in (-0.42, 0.42):
        t.tube((-5.2, y, P + 0.72), (-2.6, y, P + 0.72), 0.34, 'creme', cotes=18)
        t.boule((-2.6, y, P + 0.72), 0.29, 'rose', (1.3, 1, 1), cotes=14)
        for x in (-4.7, -3.1):
            t.tore((x, y, P + 0.72), 0.35, 0.05, 'marine', (1, 0, 0), cotes=18, fins=6)
    objets.append(t.finir_piece(R))
    objets += radar('Radar_1', M, R, 0.45, 0, P + 3.15, 0.7)
    objets += drapeau('Drapeau_1', M, R, -8.53, 0, P + 1.7, 0.85)
    objets += marin('Marin_1', M, R, -6.0, -0.9 + 1.9, P, 1.4, 0.95, salut=True)
    decorer(c, k, P, M, R, objets)
    return 'torpilleur', R, [c.finir_piece(R)] + objets


def sous_marin():
    M, R = socle_navire('SousMarin')
    c = Forme('Coque', M)
    # Un gros poisson : corps rond, ventre clair, nez arrondi
    L, n, profil = 27.6, 20 if LEGER else 46, []
    ts = [math.sin(i / n * math.pi / 2) ** 0.9 for i in range(n + 1)]  # points serrés vers le nez, qui est rond
    for t in ts:
        r = 2.15 * (math.sin(math.pi / 2 * min(1, t / 0.55)) ** 0.85) * (1 - max(0, (t - 0.72) / 0.28) ** 2) ** 0.5
        profil.append(((t - 0.5) * L, max(0.04, r), 0.05 + 0.35 * lisse(0.3, 0, t)))
    # part du tour : 0 = bâbord, 0.25 = dessus, 0.75 = dessous
    robe = lambda a: 'creme' if 0.53 < a < 0.97 else 'marine'
    mats = ['rose' if 0.80 < ts[i] < 0.838 or 0.225 < ts[i] < 0.262 else robe for i in range(n)]
    c.revolution(profil, mats, 32)
    PONT = 2.05
    c.bloc(bulle(-0.4, 9.2, 0.85, n=5), PONT - 0.45, PONT + 0.12, 'bleu', arrondi=0.12, dessus='teck')
    for x in (-7.3, 6.6):
        c.tube((x, 0, PONT), (x, 0, PONT + 0.3), 0.52, 'marine', cotes=18)
        c.tore((x, 0, PONT + 0.3), 0.3, 0.06, 'jaune', cotes=16, fins=6)
    for s in (1, -1):  # hublots, nageoires
        for i in range(5):
            x = -5.2 + i * 2.9
            r = 2.12
            q = Vector((x, s * r * 0.93, 0.85))
            axe = Vector((0, s, 0.38)).normalized()
            c.tube(q - axe * 0.12, q + axe * 0.1, 0.38, 'vitre', cotes=16)
            c.tore(q + axe * 0.1, 0.4, 0.11, 'jaune', axe, cotes=18, fins=6)
        c.rond((8.6, s * 2.1, 0.75), (1.9, 2.0, 0.22), 'rose', 0.1, rz=-s * 0.35, detail=False)
        c.rond((-12.0, s * 1.35, 0.4), (1.9, 2.4, 0.22), 'rose', 0.1, rz=s * 0.35, detail=False)
    c.rond((-12.4, 0, 1.25), (1.7, 0.24, 2.6), 'rose', 0.11, ry=-0.3, detail=False)
    c.tube((-14.3, 0, 0.4), (-13.5, 0, 0.4), 0.26, 'jaune', r2=0.3, cotes=12)
    for i in range(4):  # hélice
        a = i * math.pi / 2 + 0.4
        c.boule((-14.2, 0.55 * math.cos(a), 0.4 + 0.55 * math.sin(a)), 0.42, 'jaune', (0.25, 1 if i % 2 else 0.6, 0.6 if i % 2 else 1), cotes=10)
    # Kiosque
    c.bloc(bulle(0.9, 2.6, 1.05, n=2.6), PONT, PONT + 2.5, 'marine', haut=(0.88, 0.92), glisse=-0.1, arrondi=0.3)
    c.bloc(bulle(0.85, 2.42, 1.08, n=2.6), PONT + 1.95, PONT + 2.25, 'rose', haut=(0.98, 0.98), arrondi=0.05)
    vitres(c, 0.85, 2.42, 1.0, PONT + 1.4, 0.7, [0, 38, -38, 70, -70], 0.62, n=2.6, cadre='creme')
    for s in (1, -1):
        bouee(c, (-0.3, s * 1.05, PONT + 1.05), (0, s, 0), 0.4)
    c.tube((0.5, 0, PONT + 2.4), (0.5, 0, PONT + 4.6), 0.16, 'jaune', cotes=12)  # périscope
    c.boule((0.5, 0, PONT + 4.6), 0.2, 'jaune', cotes=12)
    c.tube((0.5, 0, PONT + 4.6), (1.05, 0, PONT + 4.6), 0.2, 'jaune', r2=0.27, cotes=14)
    c.tube((1.03, 0, PONT + 4.6), (1.09, 0, PONT + 4.6), 0.22, 'vitre', cotes=14)
    c.tube((-0.5, 0.35, PONT + 2.4), (-0.6, 0.35, PONT + 4.0), 0.06, 'creme', cotes=8)
    objets = tourelle('Tourelle_A', M, R, 4.6, PONT + 0.1, 1, 1, 0.72)
    objets += drapeau('Drapeau_1', M, R, -0.6, 0.35, PONT + 4.05, 0.7)
    objets += marin('Marin_1', M, R, -3.4, 0, PONT + 0.12, 2.9, 0.95, salut=True)
    decorer(c, None, PONT, M, R, objets)
    return 'sous-marin', R, [c.finir_piece(R)] + objets


# ---------------------------------------------------------------- Les bateaux de la boutique


def decorer(c, k, P, M, R, objets):
    """Bateau de la boutique : ses pièces en plus (voir LOOKS). Navire de base : rien."""
    if LOOK:
        LOOK(c, k, P, M, R, objets)


def filet(c, k, x0, x1, hauteur, mat, r=0.06, n=40):
    """Un trait fin qui suit les deux flancs. hauteur(t) : z, pour t de 0 à 1."""
    n = n // 2 if LEGER else n
    for cote in (1, -1):
        prec = None
        for i in range(n + 1):
            x = x0 + (x1 - x0) * i / n
            z = hauteur(i / n) if callable(hauteur) else hauteur
            q = Vector((x, cote * (k.bord(x, z) + 0.02), z))
            if prec:
                c.tube(prec, q, r, mat, cotes=6)
            prec = q


def peindre_livree(objets, coupes, regle):
    """
    La livrée : le navire entier est coupé net par des plans, puis chaque facette est repeinte.
    Les motifs traversent donc coque, passerelle et tourelles sans se décaler, comme une vraie peinture.
    coupes = [(point, normale, matières coupées), ...]   regle(x, y, z, matière, pièce) → nouvelle matière
    """
    bpy.context.view_layer.update()
    for ob in objets:
        noms = [m.name for m in ob.data.materials]
        bm = bmesh.new()
        bm.from_mesh(ob.data)
        bmesh.ops.transform(bm, matrix=ob.matrix_world, verts=bm.verts)
        for point, normale, cibles in coupes:
            faces = [f for f in bm.faces if noms[f.material_index] in cibles]
            geo = {e for f in faces for e in (f, *f.edges, *f.verts)}
            bmesh.ops.bisect_plane(bm, geom=list(geo), dist=1e-3, plane_co=point, plane_no=normale)
        for f in bm.faces:
            f.material_index = noms.index(regle(*f.calc_center_median(), noms[f.material_index], ob.name))
        bmesh.ops.transform(bm, matrix=ob.matrix_world.inverted(), verts=bm.verts)
        bm.to_mesh(ob.data)
        bm.free()


def oblique(x, pente, mats):
    """Plan de coupe vertical en travers, penché : il passe par x au niveau de l'eau et avance de `pente` par unité de hauteur."""
    return (x, 0, 0), (1, 0, -pente), mats


def mistral(c, k, P, M, R, objets):
    """La vedette rapide : arceau radar profilé, prises d'air, deux turbines."""
    for s in (1, -1):
        c.rond((-2.3, s * 1.12, P + 1.75), (0.75, 0.2, 2.1), 'creme', 0.09, ry=-0.5, detail=False)
        c.rond((-0.5, s * 1.5, P + 0.62), (1.5, 0.22, 0.42), 'marine', 0.1, ry=0.1, detail=False)
        c.tube((-9.3, s * 0.8, 0.5), (-8.2, s * 0.8, 0.55), 0.46, 'acier', r2=0.4, cotes=20)
        c.tube((-9.34, s * 0.8, 0.5), (-9.1, s * 0.8, 0.5), 0.34, 'nuit', cotes=18)
    c.rond((-2.85, 0, P + 2.72), (0.9, 2.5, 0.2), 'creme', 0.09, detail=False)
    c.tube((-2.85, 0, P + 2.8), (-2.85, 0, P + 3.0), 0.5, 'marine', r2=0.44, cotes=20)


def tempete(c, k, P, M, R, objets):
    """Le croiseur camouflé : mâts d'antennes, brise-lames."""
    for y in (0.62, -0.62):
        c.tube((-4.75, y, P + 1.0), (-4.95, y * 0.35, P + 4.6), 0.1, 'acier', r2=0.06, cotes=8)
    for h, l in ((2.4, 0.62), (3.3, 0.46), (4.1, 0.3)):
        c.tube((-4.86, -l, P + h), (-4.86, l, P + h), 0.05, 'acier', cotes=6)
    c.boule((-4.95, 0, P + 4.68), 0.13, 'rose', cotes=10)
    for s in (1, -1):
        c.rond((9.55, s * 0.62, k.z_pont(9.55) + 0.22), (0.14, 1.5, 0.5), 'bleu', 0.05, rz=s * 0.6, detail=False)


def abysse(c, k, P, M, R, objets):
    """Le chasseur furtif : bulbe sonar, barres de plongée sur le kiosque, filet lumineux."""
    c.boule((-12.7, 0, 2.75), 0.44, 'marine', (2.6, 1, 0.9), cotes=18)
    c.rond((1.5, 0, P + 1.45), (1.25, 3.7, 0.16), 'marine', 0.07, detail=False)
    def rayon(x):
        t = x / 27.6 + 0.5
        return 2.15 * math.sin(math.pi / 2 * min(1, t / 0.55)) ** 0.85 * max(0.02, 1 - max(0, (t - 0.72) / 0.28) ** 2) ** 0.5
    n = 14 if LEGER else 40
    for s in (1, -1):  # le filet : il court du nez à la poupe
        prec = None
        for i in range(n + 1):
            x = -7.4 + 19.6 * i / n
            r, a = rayon(x) + 0.02, 0.12 + 0.12 * lisse(4, 12, x)
            q = Vector((x, s * r * math.cos(a), 0.05 + r * math.sin(a)))
            if prec:
                c.tube(prec, q, 0.055, 'lueur', cotes=6)
            prec = q
        for i in range(6):  # prises d'eau du sonar
            c.rond((-6.4 + i * 0.62, s * 2.06, 1.02), (0.3, 0.14, 0.13), 'nuit', 0.04)


def colosse(c, k, P, M, R, objets):
    """Le cuirassé lourd : ceinture blindée rivetée, casemates, projecteurs."""
    n = 5 if LEGER else 9
    for i in range(n):
        x0, x1 = (-13.6 + (j) * 26.4 / n for j in (i + 0.03, i + 0.97))
        for s in (1, -1):
            pas = 1 if LEGER else 3
            for j in range(pas):  # la plaque suit la courbe de la coque
                a, b = x0 + (x1 - x0) * j / pas, x0 + (x1 - x0) * (j + 1) / pas
                pts = [(x, s * (k.bord(x, z) + e), z) for e in (0.17, -0.1) for x, z in ((a, 0.42), (b, 0.42), (b, 1.3), (a, 1.3))]
                faces = [(0, 1, 2, 3), (4, 5, 6, 7), (0, 1, 5, 4), (2, 3, 7, 6), (1, 2, 6, 5), (3, 0, 4, 7)]
                c.maillage(pts, faces, ['ardoise'] * 6)
            if not LEGER:
                for j in range(4):
                    x = x0 + (x1 - x0) * (j + 0.5) / 4
                    for z in (0.54, 1.18):
                        c.boule((x, s * (k.bord(x, z) + 0.17), z), 0.07, 'acier', cotes=6)
    for s in (1, -1):
        for x in (-5.4, 5.35):  # casemates
            y = s * (k.demi_pont(x) - 0.75)
            c.tube((x, y, P - 0.05), (x, y, P + 0.85), 0.78, 'creme', cotes=22)
            c.tube((x, y, P + 0.8), (x, y, P + 0.95), 0.84, 'marine', r2=0.7, cotes=22)
            c.tube((x + 0.3, y + s * 0.3, P + 0.45), (x + 1.35, y + s * 1.0, P + 0.62), 0.14, 'acier', r2=0.12, cotes=12)
        c.tube((-5.1, s * 1.2, P + 1.2), (-5.1, s * 1.2, P + 2.7), 0.16, 'marine', cotes=10)  # projecteurs
        c.tube((-5.35, s * 1.2, P + 2.95), (-4.7, s * 1.2, P + 2.95), 0.42, 'marine', cotes=18)
        c.tube((-4.72, s * 1.2, P + 2.95), (-4.64, s * 1.2, P + 2.95), 0.35, 'jaune', cotes=18)


def titan(c, k, P, M, R, objets):
    """Le navire amiral : filets d'or, étrave dorée, radar à faces planes."""
    V, T = 3.7, -3.35
    filet(c, k, -21.5, 21.6, lambda t: 1.62 + 0.62 * lisse(0.6, 1, t), 'jaune', 0.085)
    filet(c, k, -21.5, 19.5, 0.62, 'jaune', 0.05)
    for s in (1, -1):  # l'étrave : deux ailes d'or très fines
        for j in range(3):
            c.tube((21.9 - j * 0.35, s * (k.bord(21.9 - j * 0.35, 2.3 - j * 0.3) + 0.03), 2.35 - j * 0.3),
                   (18.7 - j * 0.9, s * (k.bord(18.7 - j * 0.9, 1.95 - j * 0.3) + 0.03), 1.95 - j * 0.3), 0.13, 'jaune', r2=0.02, cotes=8)
    c.bloc(bulle(4.0, 1.25, 0.95, T, n=5), V + 3.5, V + 5.1, 'creme', haut=(0.72, 0.72), arrondi=0.12)
    for rz, x, y in ((0, 0.98, 0), (math.pi / 2, 0, 0.78), (-math.pi / 2, 0, -0.78)):
        c.rond((4.0 + x, T + y, V + 4.3), (0.1, 0.8, 0.8), 'marine', 0.04, rz=rz, detail=False)
    c.bloc(bulle(4.0, 0.95, 0.72, T, n=5), V + 5.05, V + 5.2, 'jaune', arrondi=0.05)


# Les livrées : (coupes, règle). Les couleurs sont dans LOOKS.
def livree_mistral():
    # Trois bandes obliques sur l'avant, comme les garde-côtes
    bornes = [2.6, 4.4, 4.75, 5.15, 5.5, 5.75]
    coupes = [oblique(x, 0.75, ('bleu', 'creme')) for x in bornes]

    def regle(x, y, z, m, piece):
        if m == 'teck':
            return 'pont_peint'
        if m == 'rose' and piece.startswith('Canon'):
            return 'marine'
        if m == 'bleu' and z < 2.6:
            u = x - 0.75 * z
            i = sum(u > b for b in bornes)
            return ('bleu', 'rose', 'bleu', 'marine', 'bleu', 'rose', 'bleu')[i]
        return m
    return coupes, regle


def livree_tempete():
    # Camouflage « dazzle » : de grands éclats qui se croisent, pour tromper l'œil sur le cap et la vitesse
    plans = [(-11.6, 1.5), (-8.4, -1.7), (-5.2, 1.1), (-2.1, -1.2), (1.4, 1.7), (4.4, -1.4), (7.1, 1.2), (9.6, -1.6)]
    tout = ('creme', 'bleu', 'marine')
    coupes = [oblique(x, p, tout) for x, p in plans]
    tons = ('eclat1', 'eclat2', 'eclat3')

    def regle(x, y, z, m, piece):
        if m == 'teck':
            return 'pont_peint'
        if m in tout and z > 0.1:
            i = sum((x - p * z) > a for a, p in plans)
            return tons[i % 3]
        return m
    return coupes, regle


def livree_abysse():
    # Tuiles anéchoïques : deux noirs presque pareils, en quinconce
    xs = [-10.5 + 1.75 * i for i in range(14)]
    coupes = [oblique(x, 0, ('marine', 'creme')) for x in xs] + [((0, 0, 1.2), (0, 0, 1), ('marine',))]

    def regle(x, y, z, m, piece):
        if m in ('teck', 'bleu'):
            return 'pont_peint'
        if m in ('marine', 'creme') and z < 2.3 and abs(x) < 13:
            i = sum(x > a for a in xs)
            return 'tuile' if (i + (z > 1.2)) % 2 else 'marine' if m == 'marine' or z > -0.6 else 'creme'
        return m
    return coupes, regle


def livree_colosse():
    # Bandes de reconnaissance en travers de la plage avant, pour l'aviation amie
    bornes = [12.4 + 0.75 * i for i in range(7)]
    coupes = [((x, 0, 0), (1, 0.8, 0), ('teck',)) for x in bornes]

    def regle(x, y, z, m, piece):
        if m == 'teck':
            i = sum(x + 0.8 * y > b for b in bornes)
            return 'pont_peint' if i in (0, 7) else 'rose' if i % 2 else 'bande'
        return 'laiton' if m == 'rose' and piece.startswith('Canon') else m
    return coupes, regle


def livree_titan():
    def regle(x, y, z, m, piece):
        if m == 'teck':
            return 'pont_peint'
        return 'quille' if m == 'rose' and z < 0.4 else m
    return [], regle


# nom du fichier → (navire de base, ses pièces, sa livrée, ses couleurs)
LOOKS = {
    'mistral': (torpilleur, mistral, livree_mistral, {
        'bleu': '#eef1f0', 'creme': '#e3e8e8', 'rose': '#e2552b', 'marine': '#16283a', 'ciel': '#b9c4c9', 'pont_peint': '#8d999f',
        'miel': '#5b6870', 'brun': '#3a4650', 'jaune': '#e2552b'}),
    'tempete': (croiseur, tempete, livree_tempete, {
        'creme': '#c3cbcf', 'bleu': '#7c8d99', 'marine': '#26323c', 'rose': '#1f2a33', 'ciel': '#93a1aa', 'jaune': '#3fa9f5', 'pont_peint': '#5a6872',
        'eclat1': '#dfe4e5', 'eclat2': '#1f2b35', 'eclat3': '#7590a3', 'miel': '#64727c', 'brun': '#3a4650', 'acier': '#55646f'}),
    'abysse': (sous_marin, abysse, livree_abysse, {
        'marine': '#1b2a30', 'creme': '#101a1f', 'bleu': '#22343b', 'rose': '#24373f', 'jaune': '#b0793f', 'tuile': '#23353c', 'pont_peint': '#141f24',
        'lueur': '#52e6d2', 'acier': '#4a5a61', 'corail': '#b0793f'}),
    'colosse': (cuirasse, colosse, livree_colosse, {
        'marine': '#353f47', 'creme': '#77838a', 'rose': '#7d2622', 'ciel': '#5b666d', 'ardoise': '#2a3238', 'bleu': '#5b666d', 'jaune': '#ffd98a',
        'acier': '#566169', 'laiton': '#b58a45', 'bande': '#d9d6cc', 'pont_peint': '#7a5b41', 'miel': '#8f6d45', 'brun': '#4c3626'}),
    'titan': (porte_avions, titan, livree_titan, {
        'ardoise': '#1c2126', 'creme': '#ece5d6', 'rose': '#b98c42', 'quille': '#5c1a22', 'marine': '#14181c', 'ciel': '#3a4148', 'jaune': '#c89a4a', 'bleu': '#262c32',
        'pont_peint': '#4a3a2c', 'corail': '#c89a4a', 'miel': '#5b4630', 'brun': '#2f251b'}),
}
LOOK = None  # les pièces du bateau de la boutique en cours de fabrication


# ---------------------------------------------------------------- Le reste du décor


def caisse():
    M, R = socle_navire('Caisse')
    c = Forme('Coque', M)
    c.rond((0, 0, 0.75), (3.7, 3.7, 3.4), 'miel', 0.25, detail=False)
    for z in (-0.6, 2.1):
        c.rond((0, 0, z), (4.0, 4.0, 0.62), 'brun', 0.12, detail=False)
    for x in (1, -1):
        for y in (1, -1):
            c.rond((x * 1.75, y * 1.75, 0.75), (0.62, 0.62, 3.3), 'brun', 0.12, detail=False)
    c.tore((0, 0, 0.25), 2.75, 0.62, 'creme', cotes=32, fins=10, mat2='rose')  # une bouée la fait flotter
    c.tube((0, 0, 2.3), (0, 0, 2.55), 1.0, 'jaune', cotes=24)
    c.tube((0, 0, 2.5), (0, 0, 2.62), 0.72, 'creme', cotes=5)
    return 'caisse', R, [c.finir_piece(R)]


def avion_seul():
    M, R = socle_navire('Avion')
    c = Forme('Coque', M)
    avion(c, 0, 0, -0.62, helice=False, fin=20)
    h = Forme('Helice_1', M, (1.17, 0, 0))
    h.boule((1.2, 0, 0), 0.12, 'creme', cotes=10)
    h.rond((1.17, 0, 0), (0.05, 0.15, 1.25), 'nuit', 0.03)
    return 'avion', R, [c.finir_piece(R), h.finir_piece(R)]


def dauphin():
    M, R = socle_navire('Dauphin')
    c, n, profil = Forme('Coque', M), 30, []
    for i in range(n + 1):
        t = i / n  # 0 = queue, 1 = bec
        r = 0.62 * math.sin(math.pi * min(1, 0.04 + t * 1.02)) ** 0.75 if t < 0.78 else 0.62 * (0.60 - 0.42 * lisse(0.78, 0.9, t)) * (1 - max(0, (t - 0.9) / 0.1) ** 2) ** 0.5
        profil.append(((t - 0.5) * 4.6, max(0.03, r), -0.55 * (2 * t - 1) ** 2))
    c.revolution(profil, [lambda a: 'creme' if 0.58 < a < 0.92 else 'dauphin'] * n, 20)
    c.rond((0.0, 0, 0.72), (0.85, 0.14, 0.75), 'dauphin', 0.06, ry=-0.5)
    for s in (1, -1):
        c.rond((0.75, s * 0.6, -0.4), (0.5, 0.9, 0.12), 'dauphin', 0.05, rz=-s * 0.5)
        c.rond((-2.35, s * 0.42, -0.5), (0.5, 0.95, 0.12), 'dauphin', 0.05, rz=s * 0.5)
        c.boule((1.45, s * 0.33, -0.12), 0.06, 'nuit', cotes=8)
    return 'dauphin', R, [c.finir_piece(R)]


def naufrage():
    """Un matelot dans sa bouée : il attend qu'on vienne le chercher."""
    M, R = socle_navire('Naufrage')
    c = Forme('Coque', M)
    marin('', M, R, 0, 0, -0.62, 0, 1.15, salut=True, objet=False, piece=c)
    bouee(c, (0, 0, 0.02), (0, 0, 1), 0.62)
    return 'naufrage', R, [c.finir_piece(R)]


def cale():
    """
    La cale de lancement : rampe et rails, quais, portiques, grue, hangar. X = le sens du départ,
    l'eau commence en X = 0. Le navire glisse dans l'axe, quille sur les rails (voir anime/Cinematique.js).
    """
    M, R = socle_navire('Cale')
    c = Forme('Coque', M)
    pente, L, quai = 0.14, 92, 4.4
    sol = lambda x: -1.75 - pente * x
    for i in range(20):  # la rampe, par tronçons
        x0, x1 = -L + i * 5, -L + i * 5 + 4.9
        pts = [(x, y, z) for x in (x0, x1) for y in (-6, 6) for z in (-6, sol(x))]
        c.maillage(pts, [(0, 1, 3, 2), (4, 6, 7, 5), (0, 4, 5, 1), (2, 3, 7, 6), (1, 5, 7, 3), (0, 2, 6, 4)], ['beton'] * 6)
    for i in range(34):  # traverses et rails
        x = -L + 2 + i * 2.8
        c.rond((x, 0, sol(x) + 0.12), (0.8, 9.4, 0.4), 'poutre', 0.08, ry=math.atan(pente), detail=False)
    for y in (-2.3, 2.3):
        c.tube((-L, y, sol(-L) + 0.45), (7, y, sol(7) + 0.45), 0.2, 'nuit', cotes=8)
    for s in (1, -1):  # les quais
        c.rond((-L / 2 - 4, s * 13.2, quai - 6), (L - 6, 14.4, 12), 'beton', 0.35, detail=False)
        c.rond((-L / 2 - 4, s * 6.3, quai + 0.12), (L - 6, 0.8, 0.5), 'creme', 0.14, detail=False)
        c.rond((-7.2, s * 13.2, quai + 0.12), (0.8, 14.4, 0.5), 'creme', 0.14, detail=False)
        for i in range(5):  # défenses en pneus sur le nez du quai
            c.tore((-6.4, s * (7.55 + i * 2.27), 2.4), 0.78, 0.34, 'nuit', (1, 0, 0), cotes=20)
        c.rond((-6.95, s * 13.2, 0.1), (0.5, 14.5, 1.5), 'nuit', 0.1, detail=False)  # la marque de la marée
        for i in range(7):  # pieux de bois, et bandes de danger au bord du quai
            c.tube((-6.5, s * (6.4 + i * 2.27), -3), (-6.5, s * (6.4 + i * 2.27), quai + 0.7), 0.4, 'poutre', r2=0.36, cotes=12)
            c.tube((-6.5, s * (6.4 + i * 2.27), quai + 0.68), (-6.5, s * (6.4 + i * 2.27), quai + 0.8), 0.42, 'creme', cotes=12)
        for i in range(12):
            c.rond((-7.7, s * (6.6 + i * 1.2), quai + 0.36), (0.75, 0.62, 0.06), 'nuit', 0.02, rz=0.5, detail=False)
        for x in (-10, -24, -38):
            for d in (0, 1.0):
                c.tube((x + d, s * 7.6, quai), (x + d, s * 7.6, quai + 0.75), 0.3, 'nuit', cotes=12)
                c.boule((x + d, s * 7.6, quai + 0.8), 0.42, 'nuit', (1, 1, 0.55), cotes=12)
    H, Y = 27, 8.6  # les portiques : le navire passe dessous, l'un après l'autre
    for i, x in enumerate((-13, -28, -43, -58, -73)):
        for s in (1, -1):
            for d in (-0.9, 0.9):
                c.tube((x + d, s * Y, quai), (x + d * 0.6, s * (Y - 0.5), H), 0.34, 'acier_cale', cotes=8)
            for k in range(7):  # croisillons
                z0, z1, e = quai + k * 3.1, quai + (k + 1) * 3.1, 1 if k % 2 else -1
                c.tube((x - 0.9 * e, s * Y, z0), (x + 0.9 * e, s * Y, z1), 0.14, 'acier_cale', cotes=6)
            c.rond((x, s * Y, quai + 0.6), (3.0, 1.7, 1.2), 'marine', 0.2, detail=False)
            c.tube((x + 1.0, s * (Y - 1.6), H - 0.6), (x + 1.7, s * (Y - 2.0), H - 1.9), 0.4, 'marine', r2=0.85, cotes=16)  # projecteur
            c.boule((x + 1.72, s * (Y - 2.0), H - 1.95), 0.62, 'lueur', (0.6, 1, 0.6), cotes=14)
        for z in (H, H + 2.2):
            c.rond((x, 0, z), (1.5 if z == H else 0.7, 2 * Y + 2.2, 0.55), 'acier_cale', 0.12, detail=False)
        for k in range(8):
            y0, y1, e = -Y + k * 2.15, -Y + (k + 1) * 2.15, k % 2
            c.tube((x, y0, H + 2.2 * e), (x, y1, H + 2.2 * (1 - e)), 0.16, 'acier_cale', cotes=6)
    for s in (1, -1):
        c.rond((-43, s * (Y - 0.4), H + 0.1), (62, 0.5, 0.7), 'acier_cale', 0.1, detail=False)
    c.rond((-L - 6, 0, 18), (14, 38, 36), 'ardoise', 0.5, detail=False)  # le hangar, au bout
    c.rond((-L + 1.0, 0, 16), (0.6, 22, 27), 'nuit', 0.3, detail=False)
    for y in range(-18, 19, 3):
        if abs(y) > 11:
            c.rond((-L + 1.1, y, 18), (0.35, 0.5, 34), 'marine', 0.1, detail=False)
    c.rond((-L + 1.2, 0, 32), (0.5, 24, 3.4), 'creme', 0.2, detail=False)
    x, y = -20, 17  # la grue, sur le quai
    c.rond((x, y, quai + 1.2), (5, 5, 2.4), 'marine', 0.3, detail=False)
    for dx in (-1.4, 1.4):
        for dy in (-1.4, 1.4):
            c.tube((x + dx, y + dy, quai + 2), (x + dx * 0.7, y + dy * 0.7, 34), 0.3, 'rose', cotes=8)
    for k in range(9):
        z, e = quai + 2.5 + k * 3, 1 if k % 2 else -1
        for s in (1, -1):
            c.tube((x - 1.2 * e, y + s * 1.2, z), (x + 1.2 * e, y + s * 1.1, z + 3), 0.13, 'rose', cotes=6)
            c.tube((x + s * 1.2, y - 1.2 * e, z), (x + s * 1.1, y + 1.2 * e, z + 3), 0.13, 'rose', cotes=6)
    c.rond((x, y, 35.5), (4, 3.6, 3), 'creme', 0.4, detail=False)
    c.rond((x + 2.02, y, 35.8), (0.12, 2.6, 1.6), 'vitre', 0.05, detail=False)
    fleche = lambda t, h: Vector((x + 1.5 * t, y + 9 - 34 * t, 37.6 + 0.8 * t + h * 1.9))
    for h in (0, 1):
        c.tube(fleche(0, h), fleche(1, h), 0.24, 'rose', cotes=8)
    for k in range(17):
        c.tube(fleche(k / 17, k % 2), fleche((k + 1) / 17, (k + 1) % 2), 0.12, 'rose', cotes=6)
    c.rond((x, y + 7.6, 36.2), (3, 3, 3), 'ardoise', 0.3, detail=False)
    c.tube((x + 1.2, y - 20, 38), (x + 1.2, y - 20, 32), 0.08, 'nuit', cotes=6)
    c.boule((x + 1.2, y - 20, 31.4), 0.6, 'jaune', cotes=14)
    for px, py, d in ((-14, 11.5, 1.5), (-15.8, 11.2, 1.2), (-34, 12, 1.6), (-12, -14, 1.5), (-13.8, -13, 1.3), (-47, -12, 1.6)):
        caisson(c, px, py, quai, d, px)
    for px, py in ((-17.5, 9.8), (-18.6, 10.3), (-17, -10.2), (-32, -10)):
        tonneau(c, px, py, quai, 0.55, 1.4, 'marine')
    cordage(c, -9.5, 10, quai, 0.8)
    for px, py, rz, salut in ((-8.6, 9.0, -0.4, True), (-9.4, -9.2, 0.6, True), (-11, -8.4, 0.9, False), (-21, 8.9, -0.9, True), (-26, -8.9, 0.8, True)):
        marin('', M, R, px, py, quai, rz, 1.25, salut, objet=False, piece=c)
    return 'cale', R, [c.finir_piece(R)]


MODELES = {'cale': cale, 'cuirasse': cuirasse, 'porte-avions': porte_avions, 'croiseur': croiseur, 'torpilleur': torpilleur, 'sous-marin': sous_marin,
           'caisse': caisse, 'avion': avion_seul, 'dauphin': dauphin, 'naufrage': naufrage}


# ---------------------------------------------------------------- Peinture et export


def peindre_sommets(objets, mats):
    """Couleur de chaque matériau mat × ombre douce bleutée → couleurs des sommets, puis un seul matériau."""
    peinture = materiau('peinture', (1, 1, 1), 0.0, 0.5)
    for ob in objets:
        me = ob.data
        attribut = me.color_attributes['Ombre']
        v = np.empty(len(attribut.data) * 4, dtype=np.float32)
        attribut.data.foreach_get('color', v)
        v = v.reshape(-1, 4)
        ombre = v[:, :3].copy()
        ombre = ombre + (1 - ombre) * np.array([0.10, 0.16, 0.30])  # recoins bleus, pas noirs
        noms = [m.name for m in me.materials]
        a_part = [n for n in ('teck', 'vitre', 'lueur') if n in noms]
        teintes = np.array([(1, 1, 1) if n in a_part else lineaire(COULEURS[n]) for n in noms])
        indices = np.empty(len(me.polygons), dtype=np.int32)
        me.polygons.foreach_get('material_index', indices)
        tailles = np.empty(len(me.polygons), dtype=np.int32)
        me.polygons.foreach_get('loop_total', tailles)
        v[:, :3] = ombre * teintes[np.repeat(indices, tailles)]
        attribut.data.foreach_set('color', v.ravel())
        nouveaux = np.array([1 + a_part.index(n) if n in a_part else 0 for n in noms], dtype=np.int32)[indices]
        me.materials.clear()
        me.materials.append(peinture)
        for n in a_part:
            me.materials.append(mats[n])
        me.polygons.foreach_set('material_index', nouveaux)
        me.update()


def fabriquer(nom):
    global LOOK
    couleurs = dict(COULEURS)
    if nom in LOOKS:
        base, LOOK, livree, robe = LOOKS[nom]
        COULEURS.update(robe)
        _, racine, objets = base()
        peindre_livree(objets, *livree())
        fichier = nom
    else:
        if nom == 'cale':
            COULEURS['lueur'] = '#ffe3a6'
        fichier, racine, objets = MODELES[nom]()
    if LEGER and len(objets) > 1:
        bpy.context.view_layer.update()
        activer(objets[0])
        for ob in objets:
            ob.select_set(True)
        bpy.ops.object.join()
        objets = objets[:1]
    for ob in objets:
        activer(ob)
        bpy.ops.object.material_slot_remove_unused()
    ombres_de_contact(objets, 48)
    peindre_sommets(objets, bpy.data.materials)
    for ob in objets:
        assert len(ob.data.loops) < 65535 * 3, ob.name
    triangles = sum(len(p.vertices) - 2 for o in objets for p in o.data.polygons)
    os.makedirs(DOSSIER, exist_ok=True)
    sortie = os.path.join(DOSSIER, fichier + ('-leger' if LEGER else '') + '.glb')
    exporter(racine, sortie)
    LOOK = None
    COULEURS.clear()
    COULEURS.update(couleurs)
    print(f'OK {fichier}{"-leger" if LEGER else ""} : {triangles} triangles, {os.path.getsize(sortie) // 1024} Ko')


for nom in [a for a in sys.argv[sys.argv.index('--') + 1:] if not a.startswith('--')] or [*MODELES, *LOOKS]:
    fabriquer(nom)
