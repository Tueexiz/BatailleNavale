/**
 * De l'eau réaliste pour les cinématiques : brume d'embruns, gouttes fines et traînées d'écume.
 * Des milliers de petites images floues, dessinées en un seul appel, éclairées par le ciel du moment.
 */
import * as THREE from 'three';
import { DIRECTION_SOLEIL, hauteurEau } from '../Mer';

const alea = (min, max) => min + Math.random() * (max - min);
const NOMBRE = 5200;
const [BRUME, GOUTTE, ECUME] = [0, 1, 2];

export class Embruns {
    /** @param {object} ambiance  le temps qu'il fait (voir Ambiance.js) */
    constructor(scene, ambiance) {
        this.scene = scene;
        this.suivante = 0;
        this.vies = new Float32Array(NOMBRE);
        this.durees = new Float32Array(NOMBRE).fill(1);
        this.vitesses = new Float32Array(NOMBRE * 3);
        this.places = new Float32Array(NOMBRE * 3);
        this.formes = new Float32Array(NOMBRE * 4); // taille, opacité, angle, genre
        this.reglages = Array.from({ length: NOMBRE });
        const forme = new THREE.BufferGeometry();
        forme.setAttribute('position', new THREE.BufferAttribute(this.places, 3).setUsage(THREE.DynamicDrawUsage));
        forme.setAttribute('forme', new THREE.BufferAttribute(this.formes, 4).setUsage(THREE.DynamicDrawUsage));
        // Blanc du côté du soleil, couleur du ciel et de l'eau dans l'ombre
        const ciel = new THREE.Color().setRGB(...ambiance.cielBas), eau = new THREE.Color().setRGB(...ambiance.eauCrete);
        const clair = new THREE.Color(ambiance.lumiere).lerp(new THREE.Color(1, 1, 1), 0.55).multiplyScalar(0.55 + 0.15 * ambiance.force);
        this.points = new THREE.Points(forme, new THREE.ShaderMaterial({
            uniforms: {
                image: { value: IMAGE ??= creerImage() },
                hauteur: { value: 800 },
                clair: { value: clair },
                ombre: { value: ciel.clone().lerp(eau, 0.35).multiplyScalar(0.95) },
                soleil: { value: DIRECTION_SOLEIL },
            },
            transparent: true,
            depthWrite: false,
            vertexShader: /* glsl */ `
                attribute vec4 forme;
                uniform float hauteur;
                uniform vec3 soleil;
                varying vec4 vForme;
                varying vec2 vSoleil;
                void main() {
                    vForme = forme;
                    vec4 vue = viewMatrix * vec4(position, 1.0);
                    vSoleil = normalize((viewMatrix * vec4(soleil, 0.0)).xy + 0.001);
                    vForme.y *= smoothstep(0.25, 1.1, -vue.z); // collée à l'objectif, une bouffée s'efface
                    gl_Position = projectionMatrix * vue;
                    gl_PointSize = forme.y > 0.0 ? min(forme.x * hauteur / -vue.z, 700.0) : 0.0;
                }`,
            fragmentShader: /* glsl */ `
                uniform sampler2D image;
                uniform vec3 clair, ombre;
                varying vec4 vForme;
                varying vec2 vSoleil;
                void main() {
                    vec2 p = gl_PointCoord - 0.5;
                    float a, lumiere;
                    if (vForme.w > 0.5 && vForme.w < 1.5) { // goutte : un point net
                        a = 1.0 - smoothstep(0.2, 0.5, length(p));
                        lumiere = 0.85;
                    } else {
                        float c = cos(vForme.z), s = sin(vForme.z);
                        if (vForme.w > 1.5) p.y *= 2.6; // écume : à plat sur l'eau
                        if (abs(p.y) > 0.5) discard;
                        a = texture2D(image, mat2(c, -s, s, c) * p * 0.98 + 0.5).r;
                        lumiere = clamp(0.55 + dot(vec2(p.x, -p.y), vSoleil) * 0.9 + a * 0.25, 0.0, 1.0);
                    }
                    gl_FragColor = vec4(mix(ombre, clair, lumiere), a * vForme.y);
                    if (gl_FragColor.a < 0.004) discard;
                    #include <tonemapping_fragment>
                    #include <colorspace_fragment>
                }`,
        }));
        this.points.frustumCulled = false;
        this.points.renderOrder = 5;
        scene.add(this.points);
    }

    #emettre(genre, x, y, z, vx, vy, vz, { vie, taille, opacite, gravite, frein }) {
        const i = this.suivante;
        this.suivante = (i + 1) % NOMBRE;
        this.vies[i] = this.durees[i] = vie;
        this.places.set([x, y, z], i * 3);
        this.vitesses.set([vx, vy, vz], i * 3);
        this.formes.set([taille[0], 0, alea(0, 6.28), genre], i * 4);
        this.reglages[i] = { taille, opacite, gravite, frein };
    }

    /**
     * Une gerbe : l'eau part dans `sens` (vecteur, sa longueur = la vitesse), en éventail.
     * @param {{nombre, etale, eventail}} options  etale : largeur du départ ; eventail : dispersion, de 0 à 1
     */
    jet(lieu, sens, { nombre = 60, etale = 0.1, eventail = 0.35, ampleur = 1 } = {}) {
        const v = sens.length();
        const d = () => alea(-1, 1) * eventail * v;
        for (let i = 0; i < nombre; i++) {
            const f = alea(0.25, 1) ** 0.7;
            const [x, z] = [lieu.x + alea(-etale, etale), lieu.z + alea(-etale, etale)];
            const [vx, vy, vz] = [sens.x * f + d(), sens.y * f + Math.abs(d()) * 0.6, sens.z * f + d()];
            if (i % 4 === 0) {
                this.#emettre(BRUME, x, lieu.y, z, vx * 0.75, vy * 0.75, vz * 0.75, { vie: alea(0.7, 1.5), taille: [alea(0.12, 0.26) * ampleur, alea(0.6, 1.15) * ampleur], opacite: alea(0.24, 0.46), gravite: 3.4, frein: 1.5 });
            } else {
                this.#emettre(GOUTTE, x, lieu.y, z, vx, vy, vz, { vie: alea(0.7, 1.7), taille: [alea(0.012, 0.034), 0.01], opacite: alea(0.5, 0.95), gravite: 6.2, frein: 0.35 });
            }
        }
    }

    /** Écume qui reste sur l'eau : sillage, remous. */
    mousse(lieu, { nombre = 1, etale = 0.2, vie = 2.6, taille = 0.5, derive = null } = {}) {
        for (let i = 0; i < nombre; i++) {
            this.#emettre(ECUME, lieu.x + alea(-etale, etale), 0, lieu.z + alea(-etale, etale), derive?.x ?? 0, 0, derive?.z ?? 0, {
                vie: vie * alea(0.7, 1.2), taille: [taille * alea(0.35, 0.6), taille * alea(1.1, 1.9)], opacite: alea(0.25, 0.5), gravite: 0, frein: 1.4,
            });
        }
    }

    animer(temps, delta) {
        const { vies, durees, vitesses, places, formes } = this;
        for (let i = 0; i < NOMBRE; i++) {
            if (vies[i] <= 0) continue;
            vies[i] -= delta;
            const { taille, opacite, gravite, frein } = this.reglages[i];
            const age = Math.min(1, 1 - vies[i] / durees[i]);
            const f = Math.max(0, 1 - frein * delta);
            vitesses[i * 3] *= f;
            vitesses[i * 3 + 1] = (vitesses[i * 3 + 1] - gravite * delta) * f;
            vitesses[i * 3 + 2] *= f;
            for (let k = 0; k < 3; k++) places[i * 3 + k] += vitesses[i * 3 + k] * delta;
            const eau = hauteurEau(places[i * 3], places[i * 3 + 2], temps);
            const genre = formes[i * 4 + 3];
            if (genre === ECUME) places[i * 3 + 1] = eau + 0.03;
            else if (places[i * 3 + 1] < eau) {
                if (genre === GOUTTE) vies[i] = 0;
                else {
                    places[i * 3 + 1] = eau;
                    vitesses[i * 3 + 1] = 0;
                }
            }
            formes[i * 4] = taille[0] + (taille[1] - taille[0]) * Math.sqrt(age);
            formes[i * 4 + 1] = vies[i] <= 0 ? 0 : opacite * Math.min(1, age * 14) * (1 - age) ** 1.2;
        }
        this.points.geometry.attributes.position.needsUpdate = this.points.geometry.attributes.forme.needsUpdate = true;
    }

    redimensionner(echelle) {
        this.points.material.uniforms.hauteur.value = echelle;
    }

    retirer() {
        this.scene.remove(this.points);
        this.points.geometry.dispose();
        this.points.material.dispose();
    }
}

/** Une bouffée déchiquetée : des dizaines de taches floues, plus serrées au centre. */
let IMAGE = null;
function creerImage() {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 128;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#000';
    ctx.fillRect(0, 0, 128, 128);
    for (let i = 0; i < 90; i++) {
        const angle = alea(0, 6.28), d = 44 * Math.random() ** 0.8;
        const [x, y, r] = [64 + Math.cos(angle) * d, 64 + Math.sin(angle) * d, alea(3, 17) * (1.2 - d / 60)];
        const degrade = ctx.createRadialGradient(x, y, 0, x, y, r);
        degrade.addColorStop(0, `rgba(255,255,255,${alea(0.12, 0.42)})`);
        degrade.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.fillStyle = degrade;
        ctx.fillRect(0, 0, 128, 128);
    }
    return new THREE.CanvasTexture(canvas);
}
