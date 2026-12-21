"""
Photos d'un modèle .glb sur une mer, pour juger le résultat (le .glb est relu, comme dans le jeu).
  blender --background --factory-startup --python scripts/blender/apercu.py -- modele.glb dossier_sortie
"""
import math
import os
import sys

import bpy
from mathutils import Vector

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
from outils import utiliser_gpu  # noqa: E402

glb, dossier = sys.argv[sys.argv.index('--') + 1:][:2]
bpy.ops.wm.read_factory_settings(use_empty=True)
bpy.ops.import_scene.gltf(filepath=os.path.abspath(glb))
sc = bpy.context.scene
bpy.context.view_layer.update()

coins = [o.matrix_world @ Vector(b) for o in sc.objects if o.type == 'MESH' for b in o.bound_box]
mini = [min(p[i] for p in coins) for i in range(3)]
maxi = [max(p[i] for p in coins) for i in range(3)]
print('DIMENSIONS', 'min', [round(v, 2) for v in mini], 'max', [round(v, 2) for v in maxi])
print('OBJETS', [o.name for o in sc.objects])


def noeuds(bloc):
    bloc.use_nodes = True
    return bloc.node_tree.nodes, bloc.node_tree.links


# Mer : trois tailles de vagues superposées
bpy.ops.mesh.primitive_plane_add(size=400)
mer = bpy.context.object
m = bpy.data.materials.new('mer')
n, l = noeuds(m)
b = next(x for x in n if x.type == 'BSDF_PRINCIPLED')
b.inputs['Base Color'].default_value = (0.008, 0.035, 0.05, 1)
b.inputs['Roughness'].default_value = 0.12
coord = n.new('ShaderNodeTexCoord')
precedent = None
for echelle, force in ((1.6, 0.35), (7, 0.22), (26, 0.10)):
    t = n.new('ShaderNodeTexNoise')
    t.inputs['Scale'].default_value, t.inputs['Detail'].default_value = echelle, 4
    bump = n.new('ShaderNodeBump')
    bump.inputs['Strength'].default_value, bump.inputs['Distance'].default_value = force, 0.3 / echelle
    l.new(coord.outputs['Object'], t.inputs['Vector'])
    l.new(t.outputs[0], bump.inputs['Height'])
    if precedent:
        l.new(precedent.outputs['Normal'], bump.inputs['Normal'])
    precedent = bump
l.new(precedent.outputs['Normal'], b.inputs['Normal'])
mer.data.materials.append(m)

# Ciel dégradé et soleil de fin d'après-midi
w = bpy.data.worlds.new('ciel')
sc.world = w
n, l = noeuds(w)
fond = next(x for x in n if x.type == 'BACKGROUND')
g, sep, r = n.new('ShaderNodeTexCoord'), n.new('ShaderNodeSeparateXYZ'), n.new('ShaderNodeValToRGB')
l.new(g.outputs['Generated'], sep.inputs[0])
l.new(sep.outputs['Z'], r.inputs[0])
l.new(r.outputs[0], fond.inputs[0])
r.color_ramp.elements[0].color = (0.80, 0.66, 0.52, 1)
r.color_ramp.elements[1].color = (0.09, 0.2, 0.42, 1)
r.color_ramp.elements[1].position = 0.55
r.color_ramp.elements.new(0.14).color = (0.42, 0.52, 0.62, 1)
fond.inputs[1].default_value = 0.75
s = bpy.data.lights.new('soleil', 'SUN')
s.energy, s.angle, s.color = 5.0, 0.02, (1, 0.86, 0.7)
soleil = bpy.data.objects.new('soleil', s)
soleil.rotation_euler = (math.radians(52), 0, math.radians(38))
sc.collection.objects.link(soleil)

cam = bpy.data.objects.new('cam', bpy.data.cameras.new('cam'))
sc.collection.objects.link(cam)
sc.camera = cam
cam.data.clip_start = 0.01
sc.render.engine = 'CYCLES'
sc.cycles.samples, sc.cycles.use_denoising = 40, True
utiliser_gpu()
sc.view_settings.view_transform = 'AgX'
sc.render.resolution_x, sc.render.resolution_y = 1600, 900

L = maxi[0] - mini[0]
vues = {  # position et point visé, en longueurs de navire
    'trois-quarts': ((0.95, -0.80, 0.30), (0.06, 0, 0.07), 42),
    'profil': ((0.0, -1.5, 0.13), (0, 0, 0.09), 45),
    'dessus': ((-0.45, -0.55, 0.75), (0, 0, 0.03), 42),
    'detail': ((0.46, -0.30, 0.22), (0.08, 0, 0.12), 42),
}
for nom, (position, vise, focale) in vues.items():
    cam.location = Vector(position) * L
    cam.rotation_euler = (Vector(vise) * L - cam.location).to_track_quat('-Z', 'Y').to_euler()
    cam.data.lens = focale
    sc.render.filepath = os.path.join(os.path.abspath(dossier), nom + '.png')
    bpy.ops.render.render(write_still=True)
