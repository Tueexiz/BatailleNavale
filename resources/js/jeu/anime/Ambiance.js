/**
 * Le temps qu'il fait : plein jour, coucher de soleil ou tempête. Couleurs du ciel, de l'eau et
 * de la lumière, force des vagues ; plus la pluie et les éclairs pour la tempête.
 */
import * as THREE from 'three';
import { sons } from './Sons';

const alea = (min, max) => min + Math.random() * (max - min);

// Couleurs en lumière « linéaire » (celle des shaders), de 0 à 1
export const AMBIANCES = {
    jour: {
        soleil: [-0.55, 0.62, -0.5], lumiere: '#fff0dc', force: 3, houle: 1,
        cielBas: [0.40, 0.62, 0.70], cielHaut: [0.13, 0.36, 0.56], halo: [1, 0.86, 0.66],
        eauCreux: [0.010, 0.075, 0.125], eauCrete: [0.050, 0.245, 0.315], reflet: 0.55, sons: ['mer'],
    },
    couchant: {
        soleil: [-0.62, 0.34, -0.72], lumiere: '#ffb27a', lettres: '#17465a', force: 3.6, houle: 0.8,
        cielBas: [1.0, 0.46, 0.27], cielHaut: [0.24, 0.21, 0.42], halo: [1, 0.46, 0.36],
        eauCreux: [0.012, 0.050, 0.110], eauCrete: [0.095, 0.150, 0.225], reflet: 1.5, dorure: 1.3, sons: ['mer'],
    },
    tempete: {
        soleil: [-0.4, 0.8, -0.45], lumiere: '#cfe0ea', force: 1.7, houle: 1.75,
        cielBas: [0.27, 0.34, 0.38], cielHaut: [0.09, 0.13, 0.17], halo: [0.35, 0.42, 0.46],
        eauCreux: [0.008, 0.038, 0.055], eauCrete: [0.055, 0.150, 0.170], reflet: 0.12, sons: ['mer', 'vent', 'pluie'],
    },
};

/** Pluie (des traits qui tombent autour de la grille) et éclairs lointains. */
export class Tempete {
    constructor(scene, taille) {
        this.scene = scene;
        const nombre = 1400, cote = Math.max(16, taille * 1.5);
        const points = new Float32Array(nombre * 6);
        for (let i = 0; i < nombre; i++) {
            const [x, y, z] = [alea(0, cote), alea(0, 14), alea(0, cote)];
            points.set([x, y, z, x, y, z], i * 6);
        }
        const forme = new THREE.BufferGeometry();
        forme.setAttribute('position', new THREE.BufferAttribute(points, 3));
        forme.setAttribute('bout', new THREE.BufferAttribute(Float32Array.from({ length: nombre * 2 }, (_, i) => i % 2), 1));
        this.pluie = new THREE.LineSegments(forme, new THREE.ShaderMaterial({
            uniforms: { temps: { value: 0 }, centre: { value: new THREE.Vector3() }, cote: { value: cote } },
            transparent: true,
            depthWrite: false,
            vertexShader: /* glsl */ `
                attribute float bout;
                uniform float temps, cote;
                uniform vec3 centre;
                varying float vForce;
                void main() {
                    vec3 vent = vec3(-3.2, -17.0, 1.0);
                    vec3 p = position + vent * temps;
                    p = vec3(mod(p.x, cote) - cote * 0.5, mod(p.y, 14.0), mod(p.z, cote) - cote * 0.5) + centre;
                    p -= vent * 0.028 * bout; // le trait s'étire vers le haut
                    vForce = (1.0 - bout) * 0.34;
                    gl_Position = projectionMatrix * viewMatrix * vec4(p, 1.0);
                }`,
            fragmentShader: 'varying float vForce; void main() { gl_FragColor = vec4(0.78, 0.88, 0.92, vForce); }',
        }));
        this.pluie.frustumCulled = false;
        this.pluie.renderOrder = 6;
        scene.add(this.pluie);
        this.eclair = new THREE.HemisphereLight('#dcecff', '#46636e', 0);
        scene.add(this.eclair);
        this.prochain = 6;
        this.lueur = 0;
    }

    /** @param {THREE.Vector3} centre  le milieu de la grille regardée */
    animer(temps, delta, centre) {
        const { uniforms } = this.pluie.material;
        uniforms.temps.value = temps;
        uniforms.centre.value.copy(centre);
        this.prochain -= delta;
        if (this.prochain < 0) {
            this.prochain = alea(13, 24);
            this.lueur = 1;
            setTimeout(() => sons.jouer('tonnerre', { force: alea(0.6, 1) }), alea(900, 2200)); // le bruit arrive après la lumière
        }
        // Une seule lueur, douce : jamais de clignotement
        this.lueur = Math.max(0, this.lueur - delta * 1.6);
        this.eclair.intensity = 2.2 * Math.sin(Math.min(1, this.lueur) * Math.PI);
    }

    retirer() {
        this.scene.remove(this.pluie, this.eclair);
        this.pluie.geometry.dispose();
        this.pluie.material.dispose();
    }
}
