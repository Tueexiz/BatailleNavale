"""
Outils communs pour modéliser les navires avec Blender, par code.

Repère : X = longueur (proue vers +X), Y = largeur, Z = hauteur, Z = 0 à la flottaison.
On modélise avec 10 unités = 1 case, puis on réduit à l'export (1 unité = 1 case dans Three.js).
"""
import math
import os
import sys

import bpy
import bmesh
import numpy as np
from mathutils import Matrix, Vector

# « --leger » : version simplifiée pour les grandes parties (des dizaines de navires à l'écran)
LEGER = '--leger' in sys.argv

# ---------------------------------------------------------------- Textures


def bruit(taille, fx, fy, graine):
    """Bruit doux qui se répète sans couture (bruit blanc filtré par Fourier)."""
    alea = np.random.default_rng(graine).standard_normal((taille, taille))
    ky = np.fft.fftfreq(taille)[:, None] * taille
    kx = np.fft.fftfreq(taille)[None, :] * taille
    filtre = np.exp(-((kx / fx) ** 2 + (ky / fy) ** 2))
    n = np.real(np.fft.ifft2(np.fft.fft2(alea) * filtre))
    return (n - n.mean()) / n.std()


def image(nom, rvb, couleur=True):
    h, l, _ = rvb.shape
    img = bpy.data.images.new(nom, l, h, alpha=False)
    if not couleur:
        img.colorspace_settings.name = 'Non-Color'
    rgba = np.ones((h, l, 4), dtype=np.float32)
    rgba[..., :3] = np.clip(rvb, 0, 1)
    img.pixels.foreach_set(rgba.ravel())
    img.pack()
    return img


def normales(nom, hauteur, force):
    """Carte de normales : la pente du relief, codée en couleur."""
    dx = (np.roll(hauteur, -1, 1) - np.roll(hauteur, 1, 1)) * force
    dy = (np.roll(hauteur, -1, 0) - np.roll(hauteur, 1, 0)) * force
    n = np.dstack([-dx, -dy, np.ones_like(dx)])
    n /= np.linalg.norm(n, axis=2, keepdims=True)
    return image(nom, n * 0.5 + 0.5, couleur=False)


def textures_acier(t=512):
    """Tôles soudées, légères coulures et un peu de rouille."""
    relief, teinte = np.zeros((t, t)), np.zeros((t, t))
    alea = np.random.default_rng(4)
    for r in range(4):  # 4 rangées de tôles, décalées comme des briques
        y0, y1 = r * t // 4, (r + 1) * t // 4
        relief[y0:y0 + 2] = -1
        decal = int(alea.integers(0, t // 2))
        for c in range(2):
            x0 = (decal + c * t // 2) % t
            relief[y0:y1, x0:x0 + 2] = -1
            colonnes = np.arange(x0, x0 + t // 2) % t
            teinte[y0:y1, colonnes] = alea.uniform(-0.035, 0.035)
    coulures = np.clip(bruit(t, 45, 3, 1) - 0.7, 0, 2)
    gris = 0.84 + teinte + 0.03 * bruit(t, 8, 8, 2) + 0.015 * bruit(t, 120, 120, 3) - 0.07 * coulures
    gris[relief < 0] *= 0.82
    rouille = np.clip(bruit(t, 40, 4, 7) - 1.7, 0, 1)[..., None] * 0.35
    rvb = gris[..., None] * np.ones(3)
    rvb = rvb * (1 - rouille) + np.array([0.42, 0.25, 0.15]) * rouille
    return image('acier', rvb), normales('acier_n', relief + 0.12 * bruit(t, 14, 14, 5), 0.45)


def textures_teck(t=512, lattes=16):
    """Pont en bois : lattes dans le sens de la longueur, joints noirs."""
    alea = np.random.default_rng(9)
    pas = t // lattes
    relief, teinte = np.zeros((t, t)), np.zeros((t, t))
    for i in range(lattes):
        y = i * pas
        teinte[y:y + pas] = alea.uniform(-0.09, 0.09)
        relief[y:y + 3] = -1
        x = int(alea.integers(0, t - 4))
        relief[y:y + pas, x:x + 3] = -1
    grain = 0.035 * bruit(t, 6, 110, 11) + 0.04 * bruit(t, 5, 5, 12)
    rvb = (1 + teinte + grain)[..., None] * np.array([0.56, 0.49, 0.40])
    rvb[relief < 0] *= 0.42
    return image('teck', rvb), normales('teck_n', relief, 0.35)


# --------------------------------------------------------------- Matériaux


def materiau(nom, couleur, metal=0.0, rugosite=0.6, tex=None, relief=1.0):
    """Matériau PBR. Avec une texture, la couleur la multiplie (prévu par le format glTF)."""
    m = bpy.data.materials.new(nom)
    m.use_nodes = True
    noeuds, liens = m.node_tree.nodes, m.node_tree.links
    bsdf = next(n for n in noeuds if n.type == 'BSDF_PRINCIPLED')
    bsdf.inputs['Metallic'].default_value = metal
    bsdf.inputs['Roughness'].default_value = rugosite
    bsdf.inputs['Base Color'].default_value = (*couleur, 1)
    if tex:  # (la version légère n'a pas de relief)
        base = noeuds.new('ShaderNodeTexImage')
        base.image = tex[0]
        mix = noeuds.new('ShaderNodeMix')
        mix.data_type, mix.blend_type = 'RGBA', 'MULTIPLY'
        mix.inputs[0].default_value = 1
        a, b = [e for e in mix.inputs if e.type == 'RGBA']
        b.default_value = (*couleur, 1)
        liens.new(base.outputs['Color'], a)
        liens.new(next(s for s in mix.outputs if s.type == 'RGBA'), bsdf.inputs['Base Color'])
        if LEGER:
            return m
        rel = noeuds.new('ShaderNodeTexImage')
        rel.image = tex[1]
        nm = noeuds.new('ShaderNodeNormalMap')
        nm.inputs['Strength'].default_value = relief
        liens.new(rel.outputs['Color'], nm.inputs['Color'])
        liens.new(nm.outputs['Normal'], bsdf.inputs['Normal'])
    return m


def palette():
    acier, teck = textures_acier(), textures_teck()
    return {
        'coque': materiau('coque', (0.235, 0.275, 0.31), 0.25, 0.5, acier),
        'gris': materiau('gris', (0.33, 0.37, 0.405), 0.2, 0.52, acier),
        'sol': materiau('sol', (0.135, 0.155, 0.175), 0.1, 0.8, acier),
        'teck': materiau('teck', (0.95, 0.9, 0.82), 0.0, 0.75, teck),
        'pont': materiau('pont', (0.40, 0.46, 0.52), 0.0, 0.8, teck),  # pont d'envol peint
        'sombre': materiau('sombre', (0.105, 0.125, 0.14), 0.2, 0.55, acier),  # sous-marin
        'avion': materiau('avion', (0.045, 0.085, 0.15), 0.1, 0.5),
        'carene': materiau('carene', (0.27, 0.045, 0.035), 0.0, 0.65, acier),
        'noir': materiau('noir', (0.018, 0.02, 0.023), 0.3, 0.55),
        'canon': materiau('canon', (0.16, 0.18, 0.20), 0.65, 0.38),
        'vitre': materiau('vitre', (0.015, 0.03, 0.04), 0.0, 0.08),
        'blanc': materiau('blanc', (0.72, 0.72, 0.68), 0.0, 0.5),
        'toile': materiau('toile', (0.30, 0.28, 0.21), 0.0, 0.9),
    }


# ---------------------------------------------------------------- Géométrie


class Piece:
    """Un objet 3D fait de plusieurs formes simples. `origine` = son axe de rotation."""

    def __init__(self, nom, mats, origine=(0, 0, 0)):
        self.nom, self.mats, self.origine = nom, mats, Vector(origine)
        self.noms = list(mats)
        self.bm = bmesh.new()
        self.repere = None  # position d'un sous-ensemble (un avion, par exemple)

    def _fusionner(self, bm, mat, matrice=None, dessus=None):
        bm.normal_update()
        for f in bm.faces:
            f.material_index = self.noms.index(dessus if dessus and f.normal.z > 0.9 else mat)
        tmp = bpy.data.meshes.new('tmp')
        bm.to_mesh(tmp)
        bm.free()
        if matrice:
            tmp.transform(matrice)
        if self.repere:
            tmp.transform(self.repere)
        self.bm.from_mesh(tmp)
        bpy.data.meshes.remove(tmp)

    def boite(self, centre, dim, mat, rz=0.0, ry=0.0, biseau=0.0, dessus=None):
        if LEGER and (sorted(dim)[1] < 0.1 or max(dim) < 0.3):
            return  # détail invisible de loin
        bm = bmesh.new()
        bmesh.ops.create_cube(bm, size=1)
        bmesh.ops.transform(bm, matrix=Matrix.Diagonal((*dim, 1)), verts=bm.verts)
        if biseau:
            bmesh.ops.bevel(bm, geom=bm.edges[:], offset=biseau, segments=1, affect='EDGES')
        rotation = Matrix.Rotation(rz, 4, 'Z') @ Matrix.Rotation(ry, 4, 'Y')
        self._fusionner(bm, mat, Matrix.Translation(centre) @ rotation, dessus)

    def tube(self, p1, p2, r1, mat, r2=None, cotes=10, dessus=None):
        """Cylindre (ou cône si r2 est donné) entre deux points."""
        if LEGER:
            if r1 < 0.034:
                return
            cotes = max(5, cotes // 2)
        p1, p2 = Vector(p1), Vector(p2)
        axe = p2 - p1
        rotation = axe.to_track_quat('Z', 'Y').to_matrix().to_4x4()
        bm = bmesh.new()
        bmesh.ops.create_cone(bm, cap_ends=True, segments=cotes, radius1=r1,
                              radius2=r1 if r2 is None else r2, depth=axe.length)
        self._fusionner(bm, mat, Matrix.Translation((p1 + p2) / 2) @ rotation, dessus)

    def prisme(self, contour, z0, z1, mat, haut=(1, 1), glisse=0.0, biseau=0.04, dessus=None):
        """Volume de contour libre. `haut` rétrécit le sommet, `glisse` le décale en X."""
        cx = sum(p[0] for p in contour) / len(contour)
        cy = sum(p[1] for p in contour) / len(contour)
        bm = bmesh.new()
        bas = [bm.verts.new((x, y, z0)) for x, y in contour]
        som = [bm.verts.new((cx + (x - cx) * haut[0] + glisse, cy + (y - cy) * haut[1], z1)) for x, y in contour]
        n = len(contour)
        bm.faces.new(bas[::-1])
        bm.faces.new(som)
        for i in range(n):
            bm.faces.new((bas[i], bas[(i + 1) % n], som[(i + 1) % n], som[i]))
        bmesh.ops.recalc_face_normals(bm, faces=bm.faces)
        if biseau:
            aretes = [e for e in bm.edges if max(v.co.z for v in e.verts) > z0 + 1e-4]
            bmesh.ops.bevel(bm, geom=aretes, offset=biseau, segments=1, affect='EDGES')
        self._fusionner(bm, mat, None, dessus)

    def maillage(self, sommets, faces, mats_faces):
        """Surface donnée point par point (la coque)."""
        bm = bmesh.new()
        vs = [bm.verts.new(s) for s in sommets]
        for f, m in zip(faces, mats_faces):
            bm.faces.new([vs[i] for i in f]).material_index = self.noms.index(m)
        bmesh.ops.remove_doubles(bm, verts=bm.verts, dist=1e-4)
        bmesh.ops.dissolve_degenerate(bm, edges=bm.edges, dist=1e-5)
        bmesh.ops.recalc_face_normals(bm, faces=bm.faces)
        tmp = bpy.data.meshes.new('tmp')
        bm.to_mesh(tmp)
        bm.free()
        self.bm.from_mesh(tmp)
        bpy.data.meshes.remove(tmp)

    def terminer(self, parent=None, echelle_uv=0.3):
        """Crée l'objet Blender : textures projetées, arêtes nettes, origine sur l'axe de rotation."""
        uv = self.bm.loops.layers.uv.new('UVMap')
        bois = (self.noms.index('teck'), self.noms.index('pont'))
        self.bm.normal_update()
        for f in self.bm.faces:
            nx, ny, nz = (abs(c) for c in f.normal)
            for b in f.loops:
                x, y, z = b.vert.co
                u, v = (x, y) if nz >= max(nx, ny) else (x, z) if ny >= nx else (y, z)
                e = 0.55 if f.material_index in bois else echelle_uv  # lattes fines : le navire paraît grand
                b[uv].uv = (u * e, v * e)
            f.smooth = True
        bmesh.ops.translate(self.bm, verts=self.bm.verts, vec=-self.origine)
        me = bpy.data.meshes.new(self.nom)
        self.bm.to_mesh(me)
        self.bm.free()
        for m in self.mats.values():
            me.materials.append(m)
        me.set_sharp_from_angle(angle=math.radians(35))
        ob = bpy.data.objects.new(self.nom, me)
        ob.location = self.origine
        bpy.context.scene.collection.objects.link(ob)
        ob.parent = parent
        return ob


def lisse(a, b, x):
    """0 avant a, 1 après b, transition douce entre les deux."""
    t = min(1, max(0, (x - a) / (b - a)))
    return t * t * (3 - 2 * t)


class Coque:
    """Coque obtenue en reliant des sections (des « couples ») de la poupe à la proue."""

    def __init__(self, longueur, largeur, pont, quille, elan=1.0, tonture=0.9, gaillard=None):
        self.L, self.B, self.pont, self.quille = longueur, largeur / 2, pont, quille
        self.elan, self.tonture = elan, tonture  # elan : proue inclinée ; tonture : pont relevé à l'avant
        self.gaillard = gaillard  # (x, hauteur) : marche du pont avant surélevé

    def t(self, x):
        return min(1, max(0, x / self.L + 0.5))  # 0 = poupe, 1 = proue

    def z_pont(self, x):
        z = self.pont + self.tonture * max(0, (self.t(x) - 0.5) / 0.5) ** 2.2
        if self.gaillard:
            z += self.gaillard[1] * lisse(self.gaillard[0] - 0.12, self.gaillard[0] + 0.12, x)
        return z

    def bord(self, x, z):
        """Demi-largeur de la coque à la hauteur z."""
        h = (z - 0.16) / (self.z_pont(x) - 0.16)
        a, b = self.demi_flottaison(x), self.demi_pont(x)
        return a + (b - a) * h ** 1.5

    def demi_pont(self, x):
        t = self.t(x)
        avant = 1 - max(0, (t - 0.52) / 0.48) ** 2.3
        arriere = 0.30 + 0.70 * math.sin(math.pi / 2 * min(1, t / 0.24)) ** 0.62
        return self.B * avant * arriere

    def demi_flottaison(self, x):
        t = self.t(x)
        avant = 1 - max(0, (t - 0.46) / 0.54) ** 1.55
        arriere = 0.12 + 0.88 * math.sin(math.pi / 2 * min(1, t / 0.3)) ** 0.7
        return self.B * 0.97 * avant * arriere

    def construire(self, piece, n=24 if LEGER else 64, travers=8, mat_pont='teck'):
        sommets, faces, mats = [], [], []
        bandes = ['carene', 'carene', 'carene', 'noir', 'coque', 'coque', 'coque']  # de la quille au pont
        k = len(bandes) + 1
        for i in range(n + 1):
            t = i / n
            x = (t - 0.5) * self.L
            zp, bp, bf = self.z_pont(x), self.demi_pont(x), self.demi_flottaison(x)
            section = [(self.quille, 0), (self.quille, bf * 0.55), (self.quille * 0.6, bf * 0.93), (-0.13, bf), (0.16, bf)]
            section += [(0.16 + (zp - 0.16) * h, bf + (bp - bf) * h ** 1.5) for h in (0.35, 0.7, 1)]
            for cote in (1, -1):
                for z, y in section:
                    bas = (zp - z) / (zp - self.quille)
                    recul = 1.8 * self.elan * lisse(0.80, 1, t) * bas - 0.9 * lisse(0.12, 0, t) * bas
                    sommets.append((x - recul, cote * y, z))
        for i in range(n):
            for c in (0, k):
                a, b = i * 2 * k + c, (i + 1) * 2 * k + c
                for j, m in enumerate(bandes):
                    faces.append((a + j, b + j, b + j + 1, a + j + 1))
                    mats.append(m)
        for j, m in enumerate(bandes):  # tableau arrière
            faces.append((j, j + 1, k + j + 1, k + j))
            mats.append(m)
        piece.maillage(sommets, faces, mats)

        # Pont : une grille posée un peu sous le bord, légèrement bombée
        sommets, faces = [], []
        for i in range(n + 1):
            x = (i / n - 0.5) * self.L
            for j in range(travers + 1):
                v = j / travers * 2 - 1
                sommets.append((x, v * self.demi_pont(x) * 0.999, self.z_pont(x) - 0.03 + 0.06 * (1 - v * v)))
        for i in range(n):
            for j in range(travers):
                a = i * (travers + 1) + j
                faces.append((a, a + travers + 1, a + travers + 2, a + 1))
        piece.maillage(sommets, faces, [mat_pont] * len(faces))

    def garde_corps(self, piece, x0, x1, pas=0.55):
        for cote in (1, -1):
            precedent = None
            for i in range(int((x1 - x0) / pas) + 1):
                x = x0 + i * pas
                p = Vector((x, cote * (self.demi_pont(x) - 0.06), self.z_pont(x)))
                piece.boite(p + Vector((0, 0, 0.14)), (0.022, 0.022, 0.28), 'gris')
                if precedent:
                    for h in (0.15, 0.28):
                        haut = Vector((0, 0, h))
                        piece.tube(precedent + haut, p + haut, 0.011, 'gris', cotes=3)
                precedent = p


# ------------------------------------------------------ Éléments de navire


def fenetres(p, x, y, z, largeur, nb, rz=0.0, h=0.15):
    """Bandeau de vitres (passerelle) : des carreaux sombres séparés."""
    pas = largeur / nb
    for i in range(nb):
        d = (i + 0.5) * pas - largeur / 2
        p.boite((x - math.sin(rz) * d, y + math.cos(rz) * d, z), (0.03, pas * 0.78, h), 'vitre', rz=rz)


def hublots(p, x0, x1, y, z, pas=0.5):
    for i in range(int((x1 - x0) / pas) + 1):
        x = x0 + i * pas
        p.tube((x, y * 0.98, z), (x, y + math.copysign(0.01, y), z), 0.032, 'vitre', cotes=6)


def tourelle(nom, mats, parent, x, z, sens=1, tubes=3, e=1.0, y=0.0, longueur=3.7):
    """Tourelle qui pivote autour de son axe vertical. sens = 1 vers la proue, -1 vers la poupe."""
    p = Piece(nom, mats, (x, y, z))
    demi = [(1.35, 0.62), (0.75, 1.12), (-1.0, 1.12), (-1.45, 0.75)]
    contour = [(x + sens * a * e, y + b * e) for a, b in demi + [(a, -b) for a, b in reversed(demi)]]
    p.prisme(contour, z + 0.12 * e, z + 0.95 * e, 'gris', haut=(0.86, 0.9), glisse=-0.10 * sens * e, biseau=0.05 * e, dessus='sol')
    p.tube((x, y, z - 0.05), (x, y, z + 0.16 * e), 1.0 * e, 'sol', cotes=20)
    if e > 0.7:  # grande tourelle : télémètre et trappes
        p.boite((x - sens * 0.85 * e, y, z + 0.72 * e), (0.28 * e, 2.6 * e, 0.24 * e), 'gris', biseau=0.04)
        for c in (1, -1):
            p.boite((x - sens * 0.1 * e, y + c * 0.45 * e, z + 0.98 * e), (0.34 * e, 0.3 * e, 0.08 * e), 'gris', biseau=0.02)
            p.boite((x - sens * 0.85 * e, y + c * 1.31 * e, z + 0.72 * e), (0.16 * e, 0.03, 0.14 * e), 'vitre')
    for i in range(tubes):
        yy = y + (i - (tubes - 1) / 2) * 0.56 * e

        def point(d):  # à la distance d le long du canon, légèrement relevé
            return (x + sens * (1 + d) * e, yy, z + (0.5 + 0.07 * d) * e)
        p.tube(point(0), point(0.62), 0.19 * e, 'toile' if e > 0.7 else 'canon', r2=0.145 * e)
        p.tube(point(0.5), point(longueur * 0.5), 0.125 * e, 'canon', r2=0.105 * e)
        p.tube(point(longueur * 0.5), point(longueur), 0.092 * e, 'canon', r2=0.07 * e)
        p.tube(point(longueur - 0.02), point(longueur + 0.07), 0.088 * e, 'canon')
        p.tube(point(longueur + 0.065), point(longueur + 0.08), 0.05 * e, 'noir', cotes=8)
    return p.terminer(parent)


def radar(nom, mats, parent, x, y, z, largeur=1.5, hauteur=0.6):
    """Antenne grillagée qui tourne."""
    p = Piece(nom, mats, (x, y, z))
    p.tube((x, y, z - 0.1), (x, y, z + 0.2), 0.06, 'canon', cotes=8)
    for i in range(5):
        p.boite((x + 0.08, y, z + 0.15 + i * hauteur / 4), (0.025, largeur, 0.03), 'canon')
    for i in range(9):
        p.boite((x + 0.08, y + (i / 8 - 0.5) * largeur, z + 0.15 + hauteur / 2), (0.025, 0.025, hauteur), 'canon')
    p.boite((x - 0.03, y, z + 0.15 + hauteur / 2), (0.16, largeur * 0.3, 0.09), 'canon')
    return p.terminer(parent)


def affut(p, x, y, z, rz):
    """Petit canon antiaérien double dans sa cuve."""
    p.tube((x, y, z), (x, y, z + 0.2), 0.3, 'gris', cotes=12, dessus='sol')
    p.boite((x, y, z + 0.3), (0.2, 0.2, 0.24), 'canon', rz=rz)
    for d in (0.06, -0.06):
        a, b = x - math.sin(rz) * d, y + math.cos(rz) * d
        p.tube((a, b, z + 0.36), (a + math.cos(rz) * 0.55, b + math.sin(rz) * 0.55, z + 0.62), 0.022, 'canon', cotes=5)


def rambarde(p, points, z, h=0.26, pas=0.45):
    """Garde-corps le long d'une ligne de points (bord d'un étage)."""
    for (x0, y0), (x1, y1) in zip(points, points[1:]):
        n = max(1, round(math.hypot(x1 - x0, y1 - y0) / pas))
        for i in range(n + 1):
            x, y = x0 + (x1 - x0) * i / n, y0 + (y1 - y0) * i / n
            p.boite((x, y, z + h / 2), (0.02, 0.02, h), 'gris')
        for k in (0.5, 1):
            p.tube((x0, y0, z + h * k), (x1, y1, z + h * k), 0.01, 'gris', cotes=3)


def echelle(p, x, y, z0, z1, rz=0.0):
    """Échelle de coupée plaquée sur une paroi."""
    dx, dy = math.cos(rz) * 0.07, math.sin(rz) * 0.07
    for s in (1, -1):
        p.boite((x + s * dx, y + s * dy, (z0 + z1) / 2), (0.018, 0.018, z1 - z0), 'canon')
    for i in range(int((z1 - z0) / 0.11)):
        p.boite((x, y, z0 + 0.08 + i * 0.11), (0.14, 0.016, 0.016), 'canon', rz=rz)


def manche_a_air(p, x, y, z, h=0.45):
    """Ventilation : un tube et son pavillon tourné vers l'avant."""
    p.tube((x, y, z), (x, y, z + h), 0.07, 'gris', cotes=8)
    p.tube((x - 0.04, y, z + h), (x + 0.16, y, z + h + 0.03), 0.09, 'gris', r2=0.13, cotes=10)
    p.tube((x + 0.155, y, z + h + 0.03), (x + 0.165, y, z + h + 0.03), 0.11, 'noir', cotes=10)


def radeau(p, x, y, z, rz=0.0):
    """Radeau de sauvetage empilé."""
    p.boite((x, y, z + 0.06), (0.5, 0.26, 0.11), 'toile', rz=rz, biseau=0.045)
    p.boite((x, y, z + 0.17), (0.5, 0.26, 0.11), 'toile', rz=rz, biseau=0.045)


def ancre(p, coque, x, z, e=1.0):
    """Ancre à pattes, plaquée sur la coque sous son écubier."""
    for cote in (1, -1):
        y = cote * (coque.bord(x + 0.3, z) + 0.03)
        p.tube((x, y, z - 0.05 * e), (x, y + cote * 0.03, z + 0.34 * e), 0.035 * e, 'canon', cotes=6)
        p.boite((x, y, z - 0.08 * e), (0.34 * e, 0.07, 0.08 * e), 'canon')
        for d in (1, -1):
            p.boite((x + d * 0.14 * e, y, z + 0.03 * e), (0.06 * e, 0.06, 0.2 * e), 'canon', ry=d * 0.35)
        p.tube((x, y - cote * 0.1, z + 0.38 * e), (x, y + cote * 0.06, z + 0.38 * e), 0.11 * e, 'noir', cotes=10)


def symetrique(points):
    """Contour complet à partir de sa moitié gauche (y > 0)."""
    return points + [(x, -y) for x, y in reversed(points)]


def avion(p, x, y, z, rz=0.0, plie=False):
    """Chasseur embarqué, ailes dépliées ou repliées pour le parking."""
    p.repere = Matrix.Translation((x, y, z)) @ Matrix.Rotation(rz, 4, 'Z') @ Matrix.Rotation(-0.13, 4, 'Y')
    p.tube((0.55, 0, 0.34), (-0.1, 0, 0.34), 0.15, 'avion', r2=0.14)
    p.tube((-0.1, 0, 0.34), (-0.95, 0, 0.38), 0.14, 'avion', r2=0.05)
    p.tube((0.55, 0, 0.34), (0.66, 0, 0.34), 0.135, 'blanc', r2=0.1)
    p.boite((0.69, 0, 0.34), (0.02, 0.05, 0.62), 'noir')
    p.boite((0.02, 0, 0.5), (0.4, 0.13, 0.12), 'vitre', biseau=0.035)
    p.boite((-0.85, 0, 0.42), (0.2, 0.7, 0.025), 'avion')
    p.boite((-0.88, 0, 0.55), (0.2, 0.025, 0.28), 'avion')
    for c in (1, -1):
        p.prisme([(0.38, c * 0.08), (0.3, c * 0.48), (-0.02, c * 0.48), (-0.08, c * 0.08)], 0.26, 0.3, 'avion', biseau=0)
        if plie:
            p.boite((-0.22, c * 0.3, 0.46), (0.85, 0.035, 0.32), 'avion')
        else:
            p.prisme([(0.3, c * 0.48), (0.17, c * 1.12), (0.0, c * 1.12), (-0.02, c * 0.48)], 0.27, 0.3, 'avion', biseau=0)
            p.tube((0.09, c * 0.82, 0.3), (0.09, c * 0.82, 0.306), 0.1, 'blanc', cotes=12)
        p.tube((0.28, c * 0.3, 0.06), (0.24, c * 0.3, 0.28), 0.02, 'canon', cotes=4)
        p.tube((0.28, c * 0.33, 0.07), (0.28, c * 0.27, 0.07), 0.07, 'noir', cotes=8)
    p.repere = None


def canot(p, x, y, z, l=1.5):
    p.boite((x, y, z + 0.06), (l * 0.7, 0.3, 0.08), 'canon')
    contour = [(x + l / 2, y), (x + l * 0.28, y + 0.22), (x - l / 2, y + 0.18), (x - l / 2, y - 0.18), (x + l * 0.28, y - 0.22)]
    p.prisme(contour, z + 0.1, z + 0.38, 'blanc', haut=(1.06, 1.12), biseau=0.03, dessus='toile')


def cheminee(p, x, z0, z1, rx=0.95, ry=0.62, inclinaison=0.35):
    contour = [(x + rx * math.cos(i * math.pi / 9), ry * math.sin(i * math.pi / 9)) for i in range(18)]
    p.prisme(contour, z0, z1, 'gris', haut=(0.92, 0.92), glisse=-inclinaison, biseau=0)
    p.prisme([(a - inclinaison, b) for a, b in contour], z1 - 0.45, z1 + 0.12, 'noir', biseau=0.04)
    for c in (1, -1):  # tuyaux de vapeur
        p.tube((x + rx * 1.02, c * 0.2, z0), (x + rx * 0.97 - inclinaison, c * 0.2, z1 + 0.25), 0.05, 'canon', cotes=6)


# ----------------------------------------------------------- Finition, export


def activer(ob):
    bpy.ops.object.select_all(action='DESELECT')
    ob.select_set(True)
    bpy.context.view_layer.objects.active = ob


def nettoyer_materiaux(objets):
    """Retire de chaque objet les matériaux qu'il n'utilise pas."""
    for ob in objets:
        activer(ob)
        bpy.ops.object.material_slot_remove_unused()


def utiliser_gpu():
    """Calcule sur la carte graphique NVIDIA si elle est là (beaucoup plus rapide)."""
    try:
        prefs = bpy.context.preferences.addons['cycles'].preferences
        prefs.compute_device_type = 'OPTIX'
        prefs.get_devices()
        for d in prefs.devices:
            d.use = d.type == 'OPTIX'
        bpy.context.scene.cycles.device = 'GPU'
    except Exception as e:
        print('GPU indisponible, calcul sur le processeur :', e)


def ombres_de_contact(objets, echantillons=32):
    """Cuit l'occlusion ambiante dans les couleurs des sommets : recoins sombres, gratuits à l'affichage."""
    sc = bpy.context.scene
    sc.render.engine = 'CYCLES'
    sc.cycles.samples = echantillons
    utiliser_gpu()
    sc.world = sc.world or bpy.data.worlds.new('Monde')
    sc.world.light_settings.distance = 3.0
    for ob in objets:
        me = ob.data
        ombre = me.color_attributes.new('Ombre', 'BYTE_COLOR', 'CORNER')
        me.color_attributes.active_color = ombre
        activer(ob)
        bpy.ops.object.bake(type='AO', target='VERTEX_COLORS')
        ombre = me.color_attributes['Ombre']
        v = np.empty(len(ombre.data) * 4, dtype=np.float32)
        ombre.data.foreach_get('color', v)
        v = v.reshape(-1, 4)
        v[:, :3] = 0.35 + 0.65 * np.clip(v[:, :3], 0, 1)  # jamais tout noir
        v[:, 3] = 1
        ombre.data.foreach_set('color', v.ravel())


def demarrer(nom):
    """Scène vide, matériaux et objet racine du navire."""
    bpy.ops.wm.read_factory_settings(use_empty=True)
    racine = bpy.data.objects.new(nom, None)
    bpy.context.scene.collection.objects.link(racine)
    return palette(), racine


def finir(fichier, racine, objets):
    """Ombres, fusion (version légère) et export vers public/modeles."""
    if LEGER:
        bpy.context.view_layer.update()
        activer(objets[0])
        for ob in objets:
            ob.select_set(True)
        bpy.ops.object.join()
        objets = objets[:1]
    nettoyer_materiaux(objets)
    ombres_de_contact(objets)
    triangles = sum(len(p.vertices) - 2 for o in objets for p in o.data.polygons)
    dossier = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'public', 'modeles')
    os.makedirs(dossier, exist_ok=True)
    sortie = os.path.abspath(os.path.join(dossier, fichier + ('-leger' if LEGER else '') + '.glb'))
    exporter(racine, sortie)
    print(f'OK {os.path.basename(sortie)} : {triangles} triangles, {os.path.getsize(sortie) // 1024} Ko')


def exporter(racine, chemin):
    racine.scale = (0.1, 0.1, 0.1)  # 10 unités de modélisation = 1 case
    bpy.ops.object.select_all(action='DESELECT')
    for ob in [racine, *racine.children_recursive]:
        ob.select_set(True)
    bpy.ops.export_scene.gltf(filepath=chemin, export_format='GLB', use_selection=True, export_yup=True,
                              export_image_format='WEBP', export_image_quality=82,
                              export_vertex_color='ACTIVE', export_animations=False,
                              export_draco_mesh_compression_enable=True, export_draco_mesh_compression_level=6)
