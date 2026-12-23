"""
Icônes de profil des navires, sur fond transparent, pour l'interface.
  blender --background --factory-startup --python scripts/blender/icones.py
"""
import math
import os

import bpy

DOSSIER = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..', 'public', 'modeles'))
os.makedirs(os.path.join(DOSSIER, 'icones'), exist_ok=True)

for nom, taille in (('porte-avions', 5), ('cuirasse', 4), ('croiseur', 3), ('sous-marin', 3), ('torpilleur', 2),
                    ('titan', 5), ('colosse', 4), ('tempete', 3), ('abysse', 3), ('mistral', 2)):  # bateaux de la boutique
    bpy.ops.wm.read_factory_settings(use_empty=True)
    bpy.ops.import_scene.gltf(filepath=os.path.join(DOSSIER, nom + '.glb'))
    sc = bpy.context.scene
    # Caméra orthographique (sans perspective), de profil ; même échelle pour tous : 100 pixels = 1 case
    cam = bpy.data.objects.new('cam', bpy.data.cameras.new('cam'))
    cam.data.type, cam.data.ortho_scale = 'ORTHO', taille
    cam.location, cam.rotation_euler = (0, -20, 0.53), (math.pi / 2, 0, 0)
    sc.collection.objects.link(cam)
    sc.camera = cam
    for angle, force in ((50, 4.5), (-40, 1.5)):
        soleil = bpy.data.objects.new('soleil', bpy.data.lights.new('soleil', 'SUN'))
        soleil.data.energy = force
        soleil.rotation_euler = (math.radians(50), 0, math.radians(angle))
        sc.collection.objects.link(soleil)
    sc.render.film_transparent = True
    sc.view_settings.view_transform = 'Standard'  # couleurs franches, comme dans le jeu
    sc.render.resolution_x, sc.render.resolution_y = taille * 100, 142
    sc.render.image_settings.file_format = 'WEBP'
    sc.render.image_settings.color_mode = 'RGBA'
    sc.render.filepath = os.path.join(DOSSIER, 'icones', nom + '.webp')
    bpy.ops.render.render(write_still=True)
    print('OK icone', nom)
