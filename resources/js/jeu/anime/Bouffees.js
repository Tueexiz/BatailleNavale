/**
 * Bouffées en volume : feu, fumée, eau. Contrairement aux particules (des images plates), ce sont de
 * vraies boules 3D bosselées, éclairées en deux tons comme dans un dessin animé.
 *
 * Elles sont toutes dessinées en UN appel (InstancedMesh). Pour disparaître, une bouffée ne devient pas
 * transparente : elle se troue (le shader jette des pixels), donc aucun problème d'ordre d'affichage.
 */
import * as THREE from 'three';

const VERTEX = /* glsl */ `
    attribute vec3 claire;
    attribute vec3 sombre;
    attribute vec4 etat; // trous (0 → 1), graine, chaleur, relief
    varying vec3 vClaire, vSombre, vNormale, vPoint;
    varying vec3 vEtat;
    void main() {
        vec3 k[3];
        k[0] = vec3(2.7, 1.3, -1.9); k[1] = vec3(-1.5, 2.9, 1.7); k[2] = vec3(1.1, -1.8, 3.1);
        float bosse = 0.0;
        vec3 pente = vec3(0.0);
        for (int i = 0; i < 3; i++) {
            float a = dot(position, k[i]) + etat.y * float(i + 1);
            bosse += abs(sin(a)) / 3.0;
            pente += sign(sin(a)) * cos(a) * k[i] / 3.0;
        }
        vec3 p = position * (1.0 + etat.w * (bosse - 0.6));
        vec3 n = normalize(position - etat.w * (pente - dot(pente, position) * position));
        mat4 m = modelMatrix * instanceMatrix;
        vNormale = normalize(mat3(m) * n);
        vPoint = position;
        vClaire = claire;
        vSombre = sombre;
        vEtat = vec3(etat.x, bosse, etat.z);
        gl_Position = projectionMatrix * viewMatrix * m * vec4(p, 1.0);
    }`;

const FRAGMENT = /* glsl */ `
    uniform vec3 soleil;
    varying vec3 vClaire, vSombre, vNormale, vPoint;
    varying vec3 vEtat;
    void main() {
        float motif = 0.5 + 0.5 * sin(vPoint.x * 5.0 + vEtat.y * 9.0) * sin(vPoint.y * 6.0 - vEtat.y * 4.0) * sin(vPoint.z * 5.5 + 1.3);
        if (motif < vEtat.x * 1.02) discard;
        vec3 n = normalize(vNormale);
        float lumiere = dot(n, soleil);
        vec3 c = mix(vSombre, vClaire, smoothstep(-0.12, 0.22, lumiere));
        c += vClaire * 0.22 * smoothstep(0.62, 0.74, lumiere);        // troisième ton : le point brillant
        c += vec3(0.10, 0.20, 0.26) * max(-n.y, 0.0) * 0.35;           // la mer éclaire le dessous
        vec3 braise = mix(vec3(0.95, 0.10, 0.10), vec3(1.0, 0.36, 0.03), smoothstep(0.40, 0.56, vEtat.y)); // les creux rougeoient
        braise = mix(braise, vec3(1.0, 0.80, 0.22), smoothstep(0.56, 0.74, vEtat.y));
        c = mix(c, braise, vEtat.z);
        gl_FragColor = vec4(min(c, 1.0), 1.0); // pas de « tonemapping » : il délave les couleurs franches
        #include <colorspace_fragment>
    }`;

const lineaire = (couleurs) => couleurs.map((c) => new THREE.Color(c));

export class Bouffees {
    /** @param {{nombre, detail, soleil}} options  detail : finesse des boules (1 pour des gouttes, 4 pour de la fumée) */
    constructor(scene, { nombre, detail, soleil }) {
        this.vivantes = [];
        this.nombre = nombre;
        const forme = new THREE.IcosahedronGeometry(1, detail);
        forme.setAttribute('normal', forme.attributes.position.clone()); // boule lisse, pas à facettes
        this.champs = { claire: 3, sombre: 3, etat: 4 };
        for (const [nom, taille] of Object.entries(this.champs)) {
            this.champs[nom] = new THREE.InstancedBufferAttribute(new Float32Array(nombre * taille), taille).setUsage(THREE.DynamicDrawUsage);
            forme.setAttribute(nom, this.champs[nom]);
        }
        this.maille = new THREE.InstancedMesh(forme, new THREE.ShaderMaterial({
            uniforms: { soleil: { value: soleil } },
            vertexShader: VERTEX,
            fragmentShader: FRAGMENT,
        }), nombre);
        this.maille.count = 0;
        this.maille.frustumCulled = false;
        scene.add(this.maille);
    }

    /**
     * Fait naître une bouffée.
     * @param {THREE.Vector3} position
     * @param {THREE.Vector3} vitesse
     * @param {object} o
     *   vie      : secondes
     *   taille   : [au plus gros, à la fin]
     *   claires, sombres : suites de couleurs traversées pendant la vie (voir `teintes`)
     *   chaleur  : 1 = braise au départ ; elle refroidit en `refroidit` (part de la vie)
     *   attente  : secondes avant d'apparaître
     *   etire    : s'allonge dans le sens de la course (gouttes)
     */
    emettre(position, vitesse, o) {
        if (this.vivantes.length >= this.nombre) this.vivantes.shift();
        this.vivantes.push({
            position: position.clone(), vitesse, age: -(o.attente ?? 0), graine: Math.random() * 20,
            tour: new THREE.Quaternion().random(), relief: 0.42, gonfle: 0.22, trous: 0.55,
            gravite: 0, frein: 0, chaleur: 0, refroidit: 0.35, ...o,
        });
    }

    /** @param {(x, z) => number} eau  hauteur de l'eau : une goutte qui y retombe disparaît */
    animer(delta, eau) {
        const { claire, sombre, etat } = this.champs;
        let i = 0;
        this.vivantes = this.vivantes.filter((b) => {
            b.age += delta;
            if (b.age < 0) return true;
            const a = b.age / b.vie;
            if (a >= 1) return false;
            b.vitesse.y -= b.gravite * delta;
            b.vitesse.multiplyScalar(Math.max(0, 1 - b.frein * delta));
            b.position.addScaledVector(b.vitesse, delta);
            if (b.gravite && b.vitesse.y < 0 && b.position.y < eau(b.position.x, b.position.z)) return false;

            // Elle gonfle d'un coup (avec un petit dépassement), puis change doucement de taille
            const g = Math.min(1, a / b.gonfle) - 1;
            const pop = 1 + 2.4 * g ** 3 + 1.4 * g ** 2;
            const taille = Math.max(0.001, pop * THREE.MathUtils.lerp(b.taille[0], b.taille[1], Math.max(0, (a - b.gonfle) / (1 - b.gonfle))));
            if (b.etire) {
                const v = b.vitesse.length();
                TOUR.setFromUnitVectors(HAUT, DIRECTION.copy(b.vitesse).divideScalar(v || 1));
                ECHELLE.set(taille, taille * (1 + v * b.etire), taille);
            } else {
                TOUR.copy(b.tour);
                ECHELLE.setScalar(taille);
            }
            this.maille.setMatrixAt(i, MATRICE.compose(b.position, TOUR, ECHELLE));
            melange(b.claires, a).toArray(claire.array, i * 3);
            melange(b.sombres, a).toArray(sombre.array, i * 3);
            etat.array[i * 4] = Math.max(0, (a - b.trous) / (1 - b.trous));
            etat.array[i * 4 + 1] = b.graine + a * 0.6; // les bosses roulent lentement
            etat.array[i * 4 + 2] = b.chaleur * Math.max(0, 1 - a / b.refroidit);
            etat.array[i * 4 + 3] = b.relief;
            i++;
            return true;
        });
        this.maille.count = i;
        this.maille.instanceMatrix.needsUpdate = claire.needsUpdate = sombre.needsUpdate = etat.needsUpdate = true;
    }
}

const [MATRICE, TOUR, ECHELLE, DIRECTION] = [new THREE.Matrix4(), new THREE.Quaternion(), new THREE.Vector3(), new THREE.Vector3()];
const HAUT = new THREE.Vector3(0, 1, 0);
const COULEUR = new THREE.Color();

/** Couleur à l'âge `a` (0 → 1) dans une suite de couleurs. */
function melange(suite, a) {
    const u = a * (suite.length - 1);
    const i = Math.min(suite.length - 2, Math.floor(u));
    return suite.length === 1 ? COULEUR.copy(suite[0]) : COULEUR.lerpColors(suite[i], suite[i + 1], u - i);
}

/** Palettes, dans les tons du site. */
export const TEINTES = {
    feu: { claires: lineaire(['#ffd766', '#ff8a3d', '#66758a', '#8493a3']), sombres: lineaire(['#ff6a2b', '#d81b60', '#34445a', '#53657a']) },
    fumee: { claires: lineaire(['#66758a', '#93a2b0']), sombres: lineaire(['#34445a', '#5f7285']) },
    poudre: { claires: lineaire(['#fff4e2', '#f3efe6', '#dbe4e6']), sombres: lineaire(['#f0a7a0', '#b9c7cf', '#9db3bd']) },
    vapeur: { claires: lineaire(['#fbf8f1', '#e6eeef']), sombres: lineaire(['#b4c8d0', '#a9c3cc']) },
    eau: { claires: lineaire(['#ffffff', '#e4f4f7']), sombres: lineaire(['#8cc6d6', '#5fa9bf']) },
    ecume: { claires: lineaire(['#ffffff']), sombres: lineaire(['#b9dde6']) },
    or: { claires: lineaire(['#fff3c4', '#f4c44e']), sombres: lineaire(['#f4a24e', '#d9772f']) },
};
