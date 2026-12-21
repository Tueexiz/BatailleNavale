// Photo de chaque navire sur fond transparent, prise une seule fois dans chaque <canvas data-navire>
import * as THREE from 'three';
import { RoomEnvironment } from 'three/addons/environments/RoomEnvironment.js';
import { poserModele } from '../../resources/js/jeu/Flotte3D.js';

const rendu = new THREE.WebGLRenderer({ alpha: true, antialias: true, preserveDrawingBuffer: true });
rendu.toneMapping = THREE.ACESFilmicToneMapping;
const env = new THREE.PMREMGenerator(rendu).fromScene(new RoomEnvironment(), 0.04).texture;

async function photo(c) {
    const { navire, angle = 35, haut = 22, zoom = 1 } = c.dataset;
    const l = c.clientWidth * 2, h = c.clientHeight * 2;
    const scene = new THREE.Scene();
    scene.environment = env;
    const soleil = new THREE.DirectionalLight(0xffffff, 2.6);
    soleil.position.set(-4, 7, 5);
    scene.add(soleil);
    const groupe = new THREE.Group();
    scene.add(groupe);
    await poserModele(groupe, navire);
    const boite = new THREE.Box3().setFromObject(groupe), centre = boite.getCenter(new THREE.Vector3());
    const long = boite.getSize(new THREE.Vector3()).x;
    const cam = new THREE.PerspectiveCamera(24, l / h, 0.1, 100);
    const a = THREE.MathUtils.degToRad(+angle), b = THREE.MathUtils.degToRad(+haut);
    const d = (long * 2.75) / zoom / Math.min(1.25, l / h);
    cam.position.set(Math.sin(a) * Math.cos(b) * d, Math.sin(b) * d, Math.cos(a) * Math.cos(b) * d).add(centre);
    cam.lookAt(centre);
    rendu.setSize(l, h, false);
    rendu.render(scene, cam);
    c.width = l; c.height = h;
    c.getContext('2d').drawImage(rendu.domElement, 0, 0);
}
for (const c of document.querySelectorAll('canvas[data-navire]')) await photo(c);
document.documentElement.dataset.pret = '1';
