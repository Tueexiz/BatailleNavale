/**
 * Effets spéciaux du jeu. Les effets en volume (obus, gerbes, explosions, armes) sont dans
 * anime/EffetsAnime.js ; ici : le déroulé des animations, les ondes sur l'eau et les étincelles.
 *
 * Les étincelles sont des PARTICULES : des centaines de petites images rondes, chacune avec
 * une position, une vitesse et une durée de vie. Elles sont dessinées en un seul appel
 * (THREE.Points). Le stock est fixe : une particule morte est réutilisée.
 */
import * as THREE from 'three';
import { EffetsAnime } from './anime/EffetsAnime';

const alea = (min, max) => min + Math.random() * (max - min);

class Particules {
    constructor(scene, nombre) {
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
            blending: THREE.AdditiveBlending, // les couleurs s'additionnent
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
        this.points.renderOrder = 4;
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
        this.feux = new Particules(scene, 900);
        this.animations = []; // effets en cours : { debut, duree, maj, finir }
        this.foyers = []; // endroits qui brûlent : { position, force }
        this.temps = 0;
        this.vitesse = 1; // < 1 pendant le ralenti (Scene3D.ralentir)

        // Un seul éclair de lumière, réutilisé par toutes les explosions
        this.eclair = new THREE.PointLight(0xffa050, 0, 9, 1.6);
        scene.add(this.eclair);
        this.anime = new EffetsAnime(this, scene); // les effets en volume
    }

    /**
     * Joue une animation de `duree` secondes ; maj(p) reçoit l'avancement de 0 à 1.
     * Onglet caché : le navigateur arrête le rendu. Le minuteur de secours évite que le jeu reste bloqué.
     */
    jouer(duree, maj) {
        return new Promise((finir) => {
            this.animations.push({ debut: this.temps, duree, maj, finir });
            const secours = () => (this.vitesse < 1 && !document.hidden ? setTimeout(secours, 500) : finir()); // au ralenti, on patiente
            setTimeout(secours, duree * 1000 + 400);
        });
    }

    /** Un obus en cloche de `depart` à `arrivee`. */
    tirerObus(depart, arrivee, duree, options) {
        return this.anime.tirerObus(depart, arrivee, duree, options);
    }

    /** Raté : couronne d'eau et cercle d'écume. */
    gerbe(position) {
        return this.anime.gerbe(position);
    }

    /** Touché : boule de feu, débris, fumée, éclair. force 1 = touché, 2 = coulé. */
    explosion(position, force = 1) {
        return this.anime.explosion(position, force);
    }

    /** Éclat coloré sans feu (tir brouillé). */
    eclat(position, couleur) {
        const c = new THREE.Color(couleur).toArray();
        for (let i = 0; i < 60; i++) {
            this.feux.emettre(position.clone().setY(0.3), hasard(1.6).setY(alea(1, 3.2)), {
                vie: alea(0.6, 1.3), taille: [0.16, 0.04], couleur: [c, c], opacite: 0.9, gravite: 3,
            });
        }
        this.onde(position, couleur, 1, 1);
    }

    /** Un navire ou une caisse vient d'être posé sur l'eau. */
    remous(position) {
        this.onde(position, 0xdff2ff, 0.8, 0.9);
    }

    /** Cercle qui s'élargit sur l'eau. */
    async onde(position, couleur, rayon, duree) {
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

    /** @param {number} heureMer  l'heure de la mer : elle peut être figée, alors que `temps` avance toujours */
    animer(temps, delta, heureMer = temps) {
        this.temps = temps;
        this.animations = this.animations.filter((a) => {
            const p = Math.min(1, (temps - a.debut) / a.duree);
            a.maj(p);
            if (p === 1) a.finir();
            return p < 1;
        });

        this.anime.animer(heureMer, delta, this.foyers);
        this.feux.animer(delta);
    }

    /** Taille des particules en pixels : dépend de la hauteur de l'image et de l'angle de vue. */
    redimensionner(hauteurPixels, angleDeVue) {
        const echelle = hauteurPixels / (2 * Math.tan(THREE.MathUtils.degToRad(angleDeVue) / 2));
        this.echelle = this.feux.materiau.uniforms.hauteur.value = echelle;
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
