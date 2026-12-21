/**
 * Effets spéciaux : obus, gerbes d'eau, explosions, feu et fumée.
 *
 * Feu, fumée et gouttes sont des PARTICULES : des milliers de petites images rondes,
 * chacune avec une position, une vitesse et une durée de vie. Elles sont dessinées
 * en un seul appel (THREE.Points). Le stock est fixe : une particule morte est réutilisée.
 */
import * as THREE from 'three';

const alea = (min, max) => min + Math.random() * (max - min);

class Particules {
    /** @param {boolean} lumineuses  true : les couleurs s'additionnent (feu) ; false : elles se recouvrent (fumée, eau) */
    constructor(scene, nombre, lumineuses) {
        this.nombre = nombre;
        this.suivante = 0;
        this.vies = new Float32Array(nombre); // secondes restantes
        this.infos = new Array(nombre);
        this.positions = new Float32Array(nombre * 3);
        this.couleurs = new Float32Array(nombre * 4);
        this.formes = new Float32Array(nombre * 2); // taille, angle

        const geometrie = new THREE.BufferGeometry();
        geometrie.setAttribute('position', new THREE.BufferAttribute(this.positions, 3));
        geometrie.setAttribute('couleur', new THREE.BufferAttribute(this.couleurs, 4));
        geometrie.setAttribute('forme', new THREE.BufferAttribute(this.formes, 2));
        this.materiau = new THREE.ShaderMaterial({
            uniforms: { image: { value: creerImageFumee() }, hauteur: { value: 800 } },
            transparent: true,
            depthWrite: false,
            blending: lumineuses ? THREE.AdditiveBlending : THREE.NormalBlending,
            vertexShader: /* glsl */ `
                attribute vec4 couleur;
                attribute vec2 forme;
                uniform float hauteur;
                varying vec4 vCouleur;
                varying float vAngle;
                void main() {
                    vCouleur = couleur;
                    vAngle = forme.y;
                    vec4 vue = modelViewMatrix * vec4(position, 1.0);
                    gl_Position = projectionMatrix * vue;
                    gl_PointSize = forme.x * hauteur / -vue.z; // plus loin = plus petit
                }`,
            fragmentShader: /* glsl */ `
                uniform sampler2D image;
                varying vec4 vCouleur;
                varying float vAngle;
                void main() {
                    vec2 p = gl_PointCoord - 0.5;
                    float c = cos(vAngle), s = sin(vAngle);
                    float forme = texture2D(image, mat2(c, -s, s, c) * p + 0.5).r;
                    gl_FragColor = vec4(vCouleur.rgb, vCouleur.a * forme);
                    #include <colorspace_fragment>
                }`,
        });
        this.points = new THREE.Points(geometrie, this.materiau);
        this.points.frustumCulled = false; // les particules bougent : on ne calcule pas leur boîte
        this.points.renderOrder = lumineuses ? 4 : 3;
        scene.add(this.points);
    }

    /** Fait naître une particule. `taille` et `couleur` vont de la valeur de départ à celle de fin. */
    emettre(position, vitesse, { vie, taille: [t0, t1], couleur: [c0, c1], opacite = 1, gravite = 0, frein = 0 }) {
        const i = this.suivante;
        this.suivante = (i + 1) % this.nombre;
        this.vies[i] = vie;
        this.infos[i] = { vie, vitesse, t0, t1, c0, c1, opacite, gravite, frein };
        this.positions.set([position.x, position.y, position.z], i * 3);
        this.formes[i * 2 + 1] = alea(0, 6.28);
    }

    animer(delta) {
        for (let i = 0; i < this.nombre; i++) {
            if (this.vies[i] <= 0) continue;
            this.vies[i] -= delta;
            const n = this.infos[i];
            const age = Math.min(1, 1 - this.vies[i] / n.vie); // 0 → 1
            n.vitesse.y -= n.gravite * delta;
            n.vitesse.multiplyScalar(Math.max(0, 1 - n.frein * delta));
            this.positions[i * 3] += n.vitesse.x * delta;
            this.positions[i * 3 + 1] = Math.max(0.01, this.positions[i * 3 + 1] + n.vitesse.y * delta);
            this.positions[i * 3 + 2] += n.vitesse.z * delta;
            this.formes[i * 2] = this.vies[i] <= 0 ? 0 : n.t0 + (n.t1 - n.t0) * Math.sqrt(age);
            for (let k = 0; k < 3; k++) this.couleurs[i * 4 + k] = n.c0[k] + (n.c1[k] - n.c0[k]) * age;
            // Apparition rapide, disparition douce
            this.couleurs[i * 4 + 3] = n.opacite * Math.min(1, age * 12) * (1 - age) ** 1.3;
        }
        const { attributes } = this.points.geometry;
        attributes.position.needsUpdate = attributes.couleur.needsUpdate = attributes.forme.needsUpdate = true;
    }
}

export class Effets3D {
    constructor(scene) {
        this.scene = scene;
        this.fumees = new Particules(scene, 1600, false);
        this.feux = new Particules(scene, 900, true);
        this.animations = []; // effets en cours : { debut, duree, maj, finir }
        this.foyers = []; // endroits qui brûlent : { position, force }
        this.temps = 0;

        // Un seul éclair de lumière, réutilisé par toutes les explosions
        this.eclair = new THREE.PointLight(0xffa050, 0, 9, 1.6);
        scene.add(this.eclair);
        this.obus = new THREE.Mesh(
            new THREE.SphereGeometry(0.055, 10, 8).scale(1, 1, 2.6),
            new THREE.MeshBasicMaterial({ color: 0xffd9a0 }),
        );
    }

    /**
     * Joue une animation de `duree` secondes ; maj(p) reçoit l'avancement de 0 à 1.
     * Onglet caché : le navigateur arrête le rendu. Le setTimeout évite que le jeu reste bloqué.
     */
    jouer(duree, maj) {
        return new Promise((finir) => {
            this.animations.push({ debut: this.temps, duree, maj, finir });
            setTimeout(finir, duree * 1000 + 400);
        });
    }

    /** Un obus en cloche de `depart` à `arrivee`, avec une traînée de fumée. */
    async tirerObus(depart, arrivee, duree) {
        const obus = this.obus.clone();
        this.scene.add(obus);
        const hauteur = 1.5 + depart.distanceTo(arrivee) * 0.16;
        const position = (p) => new THREE.Vector3().lerpVectors(depart, arrivee, p).setY(
            THREE.MathUtils.lerp(depart.y, arrivee.y, p) + Math.sin(p * Math.PI) * hauteur,
        );
        await this.jouer(duree, (p) => {
            obus.position.copy(position(p));
            obus.lookAt(position(Math.min(1.02, p + 0.02)));
            this.fumees.emettre(obus.position, new THREE.Vector3(alea(-0.1, 0.1), 0.05, alea(-0.1, 0.1)), {
                vie: 0.7, taille: [0.1, 0.32], couleur: [[0.75, 0.72, 0.68], [0.5, 0.5, 0.52]], opacite: 0.35,
            });
        });
        this.scene.remove(obus);
    }

    /** Raté : colonne d'eau et cercle d'écume. */
    gerbe(position, teinte = [0.85, 0.93, 1]) {
        for (let i = 0; i < 75; i++) {
            const angle = alea(0, 6.28);
            const ecart = alea(0, 0.55) * Math.random();
            this.fumees.emettre(
                position.clone().add(new THREE.Vector3(Math.cos(angle) * 0.08, 0, Math.sin(angle) * 0.08)),
                new THREE.Vector3(Math.cos(angle) * ecart, alea(1.2, 4.2) * (1 - ecart), Math.sin(angle) * ecart),
                { vie: alea(0.7, 1.5), taille: [0.1, alea(0.22, 0.5)], couleur: [teinte, teinte.map((c) => c * 0.85)], opacite: 0.55, gravite: 4.6 },
            );
        }
        this.#onde(position, 0xdff2ff, 0.95, 1.5);
    }

    /** Touché : boule de feu, étincelles, fumée noire, éclair. force 1 = touché, 2 = coulé. */
    explosion(position, force = 1) {
        const centre = position.clone().setY(position.y + 0.25);
        for (let i = 0; i < 26 * force; i++) {
            this.feux.emettre(centre.clone().add(hasard(0.12 * force)), hasard(1.3 * force).setY(alea(0.2, 1.8) * force), {
                vie: alea(0.35, 0.85), taille: [0.3, alea(0.8, 1.5) * force ** 0.5], couleur: [[1, 0.72, 0.3], [0.75, 0.1, 0.01]], opacite: 0.55, frein: 2.2,
            });
        }
        for (let i = 0; i < 34 * force; i++) {
            this.feux.emettre(centre, hasard(3.2).setY(alea(1.5, 5)), {
                vie: alea(0.5, 1.2), taille: [0.075, 0.03], couleur: [[1, 0.85, 0.5], [1, 0.25, 0.03]], gravite: 6,
            });
        }
        for (let i = 0; i < 24 * force; i++) {
            this.fumees.emettre(centre.clone().add(hasard(0.2)), hasard(0.6).setY(alea(0.5, 1.7)), {
                vie: alea(1.4, 2.8), taille: [0.4, alea(1.1, 2)], couleur: [[0.1, 0.085, 0.075], [0.28, 0.27, 0.27]], opacite: 0.6, frein: 0.9,
            });
        }
        this.#onde(position, 0xffc890, 1.1 * force, 0.8);
        this.eclair.position.copy(centre).setY(1.1);
        this.jouer(0.55, (p) => (this.eclair.intensity = 60 * force * (1 - p) ** 2));
    }

    /** Éclat coloré sans feu (caisse ramassée, tir brouillé). */
    eclat(position, couleur) {
        const c = new THREE.Color(couleur).toArray();
        for (let i = 0; i < 60; i++) {
            this.feux.emettre(position.clone().setY(0.3), hasard(1.6).setY(alea(1, 3.2)), {
                vie: alea(0.6, 1.3), taille: [0.16, 0.04], couleur: [c, c], opacite: 0.9, gravite: 3,
            });
        }
        this.#onde(position, couleur, 1, 1);
    }

    /** Un navire ou une caisse vient d'être posé sur l'eau. */
    remous(position) {
        this.#onde(position, 0xdff2ff, 0.8, 0.9);
    }

    /** Cercle qui s'élargit sur l'eau. */
    async #onde(position, couleur, rayon, duree) {
        const materiau = new THREE.MeshBasicMaterial({ color: couleur, transparent: true, depthWrite: false });
        const anneau = new THREE.Mesh(FORME_ONDE, materiau);
        anneau.rotation.x = -Math.PI / 2;
        anneau.position.copy(position).setY(position.y + 0.1); // juste au-dessus des vagues
        this.scene.add(anneau);
        await this.jouer(duree, (p) => {
            anneau.scale.setScalar(0.1 + rayon * (1 - (1 - p) ** 2));
            materiau.opacity = 0.7 * (1 - p) ** 1.5;
        });
        this.scene.remove(anneau);
        materiau.dispose();
    }

    animer(temps, delta) {
        this.temps = temps;
        this.animations = this.animations.filter((a) => {
            const p = Math.min(1, (temps - a.debut) / a.duree);
            a.maj(p);
            if (p === 1) a.finir();
            return p < 1;
        });

        // Les foyers : un peu de feu et de fumée à chaque image (au plus 24 foyers, choisis au hasard)
        const chance = Math.min(1, 24 / Math.max(1, this.foyers.length)) * Math.min(delta, 0.05);
        for (const { position, force } of this.foyers) {
            if (Math.random() < 9 * chance * force) {
                this.feux.emettre(position.clone().add(hasard(0.11).setY(0)), hasard(0.06).setY(alea(0.25, 0.6)), {
                    vie: alea(0.4, 0.8), taille: [0.26, 0.07], couleur: [[1, 0.55, 0.14], [0.7, 0.08, 0.01]], opacite: 0.75,
                });
            }
            if (Math.random() < 6 * chance) {
                this.fumees.emettre(position.clone().setY(position.y + 0.2), new THREE.Vector3(alea(0.08, 0.2), alea(0.35, 0.6), alea(-0.05, 0.05)), {
                    vie: alea(2, 3.4), taille: [0.16, alea(0.55, 0.85)], couleur: [[0.06, 0.055, 0.05], [0.24, 0.24, 0.25]], opacite: 0.42,
                });
            }
        }
        this.fumees.animer(delta);
        this.feux.animer(delta);
    }

    /** Taille des particules en pixels : dépend de la hauteur de l'image et de l'angle de vue. */
    redimensionner(hauteurPixels, angleDeVue) {
        const echelle = hauteurPixels / (2 * Math.tan(THREE.MathUtils.degToRad(angleDeVue) / 2));
        this.fumees.materiau.uniforms.hauteur.value = this.feux.materiau.uniforms.hauteur.value = echelle;
    }
}

const FORME_ONDE = new THREE.RingGeometry(0.82, 1, 48);

/** Vecteur au hasard dans un cube de côté 2 × `rayon`. */
function hasard(rayon) {
    return new THREE.Vector3(alea(-rayon, rayon), alea(-rayon, rayon), alea(-rayon, rayon));
}

/** Image d'une bouffée : plusieurs taches floues superposées, en niveaux de gris. */
function creerImageFumee() {
    const canvas = document.createElement('canvas');
    canvas.width = canvas.height = 128;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#000';
    ctx.fillRect(0, 0, 128, 128);
    for (let i = 0; i < 26; i++) {
        const angle = alea(0, 6.28);
        const d = alea(0, 26);
        const [x, y, r] = [64 + Math.cos(angle) * d, 64 + Math.sin(angle) * d, alea(14, 34)];
        const degrade = ctx.createRadialGradient(x, y, 0, x, y, r);
        degrade.addColorStop(0, 'rgba(255,255,255,0.3)');
        degrade.addColorStop(1, 'rgba(255,255,255,0)');
        ctx.fillStyle = degrade;
        ctx.fillRect(0, 0, 128, 128);
    }
    return new THREE.CanvasTexture(canvas);
}
