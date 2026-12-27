/**
 * Le décor : le ciel et une mer avec de VRAIES vagues.
 *
 * La mer est un plan très découpé. Deux petits programmes (SHADERS) tournent sur la carte graphique :
 *   - pour chaque point du plan (vertex shader) : il monte et descend selon la formule des vagues ;
 *   - pour chaque pixel (fragment shader) : couleur de l'eau, reflet du ciel, écume, ombre des navires,
 *     et la grille de jeu, peinte DANS l'eau.
 *
 * Le secret : la formule des vagues existe aussi en JavaScript (hauteurEau). Navires, caisses
 * et pions savent donc à quelle hauteur est l'eau sous eux, et flottent vraiment dessus.
 */
import * as THREE from 'three';
import { AMBIANCES } from './anime/Ambiance';
import { TELEPHONE } from './fluidite';

export const DIRECTION_SOLEIL = new THREE.Vector3(-0.55, 0.62, -0.5).normalize();

// Quatre vagues superposées : angle, longueur (en cases), hauteur
const VAGUES = [[0.5, 9, 0.075], [1.15, 5.6, 0.05], [-0.25, 3.7, 0.03], [2.1, 2.5, 0.016]].map(([angle, longueur, h]) => {
    const k = (Math.PI * 2) / longueur;
    return { x: Math.cos(angle) * k, z: Math.sin(angle) * k, h, v: Math.sqrt(k) * 1.25 };
});

// Force des vagues : 1 = beau temps (voir anime/Ambiance.js)
let houle = 1;

/** Hauteur de l'eau au point (x, z), à l'instant t. exp(sin - 1) : crêtes pointues, creux larges. */
export function hauteurEau(x, z, t) {
    let y = 0;
    for (const o of VAGUES) y += o.h * (2 * Math.exp(Math.sin(x * o.x + z * o.z - t * o.v) - 1) - 0.93);
    return y * houle;
}

// Couleur du ciel selon la direction où l'on regarde : utilisée par le ciel ET par les reflets de la mer
const CIEL = /* glsl */ `
    uniform vec3 soleil, cielBas, cielHaut, halo;
    vec3 ciel(vec3 d) {
        vec3 c = mix(cielBas, cielHaut, smoothstep(0.0, 0.65, max(d.y, 0.0)));
        float s = max(dot(normalize(d), soleil), 0.0);
        return c + halo * (pow(s, 8.0) * 0.22 + pow(s, 400.0) * 2.0);
    }`;

const VERTEX_MER = /* glsl */ `
    uniform float temps;
    uniform float portee;
    uniform vec4 ondes[4];
    varying vec3 vMonde;
    varying vec2 vPente;
    varying float vHaut;
    void main() {
        vec4 m = modelMatrix * vec4(position, 1.0);
        float loin = 1.0 - smoothstep(portee, portee * 4.5, length(m.xz)); // au large, la mer est plate
        float y = 0.0;
        vec2 pente = vec2(0.0);
        for (int i = 0; i < 4; i++) { // même formule que hauteurEau
            float p = dot(m.xz, ondes[i].xy) - temps * ondes[i].w;
            float e = 2.0 * exp(sin(p) - 1.0);
            y += ondes[i].z * (e - 0.93);
            pente += ondes[i].z * e * cos(p) * ondes[i].xy;
        }
        m.y += y * loin;
        vPente = pente * loin;
        vHaut = y * loin;
        vMonde = m.xyz;
        gl_Position = projectionMatrix * viewMatrix * m;
    }`;

const FRAGMENT_MER = /* glsl */ `
    uniform float temps;
    uniform float portee, reflet, dorure, houle;
    uniform vec3 eauCreux, eauCrete;
    uniform sampler2D vagues;
    uniform vec4 grilles[2];     // x, z du coin, taille, visibilité
    uniform vec3 traits[2];      // couleur des lignes
    uniform sampler2D casesA;    // couleur de chaque case : 1 pixel = 1 case
    uniform sampler2D casesB;
    uniform vec4 navires[NB];    // x, z, angle, demi-longueur
    uniform float largeurs[NB];
    uniform int nbNavires;
    uniform sampler2D masque;    // silhouette des lettres géantes, vue de face (voir Lettres.js)
    uniform float lettresX;      // leur milieu
    uniform vec4 lettres;        // z de la façade, demi-largeur, hauteur, épaisseur (0 = pas de lettres)
    varying vec3 vMonde;
    varying vec2 vPente;
    varying float vHaut;
    ${CIEL}

    float lettre(vec3 p, float flou) {
        vec2 uv = vec2((p.x - lettresX) / lettres.y * 0.5 + 0.5, p.y / lettres.z);
        if (uv.x < 0.0 || uv.x > 1.0 || uv.y < 0.0 || uv.y > 1.0) return 0.0;
        return textureLod(masque, uv, flou).r;
    }
    // Petites rides : une image de vagues, agrandie, tournée et déplacée avec le temps
    vec2 ride(vec2 p, float echelle, float angle, vec2 vitesse) {
        float c = cos(angle), s = sin(angle);
        vec2 n = texture2D(vagues, mat2(c, -s, s, c) * p * echelle + vitesse * temps).xy * 2.0 - 1.0;
        return mat2(c, s, -s, c) * n;
    }
    // Distance arrondie à un rectangle : 1 = au bord de la coque
    float coque(vec2 q) { return pow(q.x * q.x * q.x + q.y * q.y * q.y, 0.3333); }

    void peindreGrille(inout vec3 col, vec2 g, vec2 w, float eclat, vec4 grille, vec3 trait, sampler2D cases) {
        if (grille.w <= 0.0 || any(lessThan(g, vec2(-0.05))) || any(greaterThan(g, vec2(grille.z + 0.05)))) return;
        vec4 fond = texture2D(cases, (clamp(floor(g), 0.0, grille.z - 1.0) + 0.5) / grille.z);
        col = mix(col, fond.rgb, fond.a * grille.w);
        vec2 l = abs(fract(g + 0.5) - 0.5);
        float ligne = 1.0 - min(smoothstep(0.006, 0.006 + w.x * 1.3, l.x), smoothstep(0.006, 0.006 + w.y * 1.3, l.y));
        vec2 b = min(g, grille.z - g);
        float bordure = 1.0 - smoothstep(0.05, 0.05 + max(w.x, w.y), min(b.x, b.y));
        col = mix(col, trait, max(ligne * 0.3, bordure * 0.75) * grille.w * eclat);
    }

    void main() {
        vec2 p = vMonde.xz;
        vec3 o = cameraPosition - vMonde;
        float dist = length(o);
        o /= dist;

        // 1. Orientation de l'eau : grandes vagues + rides
        vec2 r = ride(p, 0.11, 1.9, vec2(-0.011, 0.013)) * 0.5 + ride(p, 0.31, 3.7, vec2(0.02, -0.02)) * 0.4
               + ride(p, 0.83, 5.1, vec2(-0.03, 0.04)) * 0.3;
        vec2 pente = vPente * 1.5 + r * 0.2 / (1.0 + dist * 0.03);
        vec3 n = normalize(vec3(-pente.x, 1.0, -pente.y));
        float h = vHaut / houle; // les couleurs et l'écume ne débordent pas quand la mer grossit
        vec3 eau = mix(eauCreux, eauCrete, clamp(0.42 + h * 3.2 + r.x * 0.16, 0.0, 1.0));

        // 2. Ombre, puis écume au ras de chaque coque
        float ombre = 0.0, ecume = 0.0;
        for (int i = 0; i < NB; i++) {
            if (i >= nbNavires) break;
            vec4 navire = navires[i];
            vec2 d = p - navire.xy;
            if (navire.w <= 0.0 || dot(d, d) > (navire.w + 1.2) * (navire.w + 1.2)) continue; // trop loin
            float c = cos(navire.z), s = sin(navire.z);
            mat2 tour = mat2(c, s, -s, c);
            float bord = (coque(abs(tour * d) / vec2(navire.w, largeurs[i])) - 1.0) * largeurs[i];
            ecume = max(ecume, (1.0 - smoothstep(0.0, 0.13, bord)) * smoothstep(-0.2, 0.5, r.x + r.y + 0.35 - bord * 3.0));
            ombre = max(ombre, 1.0 - smoothstep(0.7, 1.35, coque(abs(tour * (d + soleil.xz * 0.3)) / vec2(navire.w, largeurs[i] * 1.5))));
        }
        if (lettres.w > 0.0) {
            // Ombre : en remontant vers le soleil, croise-t-on une lettre ?
            float k = (lettres.x - p.y) / soleil.z;
            if (k > 0.0) ombre = max(ombre, 0.8 * lettre(vMonde + soleil * k, 1.5));
            // Écume là où l'eau touche le pied des lettres
            float d = abs(p.y - lettres.x + lettres.w * 0.5) - lettres.w * 0.5;
            ecume = max(ecume, lettre(vec3(p.x + r.x * 0.1, 0.3, 0.0), 2.5) * (1.0 - smoothstep(0.02, 0.5, d)) * smoothstep(-0.3, 0.5, r.x + r.y + 0.3 - d));
        }
        eau *= 1.0 - 0.6 * ombre;

        // 3. Vue de face, l'eau montre sa couleur ; vue de biais, elle reflète le ciel (effet Fresnel)
        vec3 renvoi = reflect(-o, n);
        renvoi.y = abs(renvoi.y);
        float f = 0.02 + 0.62 * pow(1.0 - max(dot(n, o), 0.0), 5.0);
        vec3 col = mix(eau, ciel(renvoi), f * (1.0 - 0.5 * ombre));
        col += halo * pow(max(dot(renvoi, soleil), 0.0), 260.0) * reflet * (1.0 - ombre);
        col += halo * pow(max(dot(renvoi, soleil), 0.0), 14.0) * dorure * (1.0 - ombre); // soleil bas : l'eau se dore

        // Reflet des lettres : le rayon réfléchi rencontre-t-il leur façade ?
        if (lettres.w > 0.0) {
            vec3 m = reflect(-o, normalize(mix(n, vec3(0.0, 1.0, 0.0), 0.5)));
            float k = (lettres.x - p.y) / m.z;
            if (k > 0.0) col = mix(col, vec3(0.50, 0.64, 0.67), lettre(vMonde + m * k, 1.0 + k * 0.3) * (0.16 + 0.6 * f));
        }

        // 4. Les grilles suivent les vagues et se brisent avec les rides ; l'écume passe par-dessus
        vec2 q = p + r * 0.025, w = fwidth(q);
        float eclat = 0.8 + r.x * 0.4;
        peindreGrille(col, q - grilles[0].xy, w, eclat, grilles[0], traits[0], casesA);
        peindreGrille(col, q - grilles[1].xy, w, eclat, grilles[1], traits[1], casesB);
        ecume = max(ecume, smoothstep(0.12, 0.2, h + (r.x - r.y) * 0.05) * smoothstep(0.1, 0.8, r.x * 0.9 + r.y * 0.7 + 0.25) * 0.5);
        col = mix(col, vec3(0.80, 0.88, 0.88), ecume * 0.85);

        // 5. Brume à l'horizon
        col = mix(col, ciel(normalize(vec3(-o.x, 0.02, -o.z))), smoothstep(portee * 1.33, portee * 10.0, dist));
        gl_FragColor = vec4(col, 1.0);
        #include <tonemapping_fragment>
        #include <colorspace_fragment>
    }`;

const COULEURS = ['cielBas', 'cielHaut', 'halo', 'eauCreux', 'eauCrete']; // celles que l'ambiance change

export class Mer {
    /**
     * @param {object} options
     *   soleil     : direction du soleil
     *   maxNavires : combien de coques au plus ont de l'écume et une ombre
     *   portee     : distance (en cases) jusqu'où l'eau a des vagues
     *   finesse    : demi-largeur de la zone où le plan est très découpé
     */
    constructor(scene, renderer, { soleil = DIRECTION_SOLEIL, maxNavires = 12, portee = 30, finesse = 16 } = {}) {
        this.maxNavires = maxNavires;
        this.uniforms = {
            temps: { value: 0 },
            soleil: { value: soleil },
            portee: { value: portee },
            vagues: { value: creerTextureVagues() },
            ondes: { value: VAGUES.map((o) => new THREE.Vector4(o.x, o.z, o.h, o.v)) },
            grilles: { value: [new THREE.Vector4(0, 0, 0, 0), new THREE.Vector4(0, 0, 0, 0)] },
            traits: { value: [new THREE.Color(), new THREE.Color()] },
            casesA: { value: null },
            casesB: { value: null },
            navires: { value: Array.from({ length: maxNavires }, () => new THREE.Vector4(0, 0, 0, 0)) },
            largeurs: { value: new Array(maxNavires).fill(1) },
            nbNavires: { value: 0 },
            masque: { value: null },
            lettres: { value: new THREE.Vector4(0, 1, 1, 0) },
            lettresX: { value: 0 },
            reflet: { value: 0 }, // éclat du soleil sur l'eau
            dorure: { value: 0 },
            houle: { value: 1 },
            ...Object.fromEntries(COULEURS.map((nom) => [nom, { value: new THREE.Vector3() }])),
        };
        this.scene = scene;
        this.renderer = renderer;
        this.ciel = this.#creerCiel();
        this.plan = this.#creerPlan(finesse);
        scene.add(this.plan);
        this.habiller(AMBIANCES.jour);
    }

    /** Change le temps qu'il fait : couleurs du ciel et de l'eau, force des vagues (voir anime/Ambiance.js). */
    habiller(ambiance) {
        houle = ambiance.houle;
        const { ondes, reflet } = this.uniforms;
        ondes.value.forEach((onde, i) => (onde.z = VAGUES[i].h * houle));
        reflet.value = ambiance.reflet;
        this.uniforms.dorure.value = ambiance.dorure ?? 0;
        this.uniforms.houle.value = houle;
        COULEURS.forEach((nom) => this.uniforms[nom].value.set(...ambiance[nom]));

        // Le ciel éclaire aussi les navires (reflets sur le métal) : on le "photographie"
        const pmrem = new THREE.PMREMGenerator(this.renderer);
        this.scene.environment?.dispose();
        this.scene.environment = pmrem.fromScene(new THREE.Scene().add(this.ciel), 0, 0.1, 3000).texture;
        pmrem.dispose();
        this.scene.add(this.ciel);
    }

    /** Une immense sphère vue de l'intérieur. */
    #creerCiel() {
        return new THREE.Mesh(
            new THREE.SphereGeometry(1500, 32, 16),
            new THREE.ShaderMaterial({
                uniforms: this.uniforms,
                side: THREE.BackSide,
                depthWrite: false,
                vertexShader: 'varying vec3 vD; void main() { vD = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
                fragmentShader: `varying vec3 vD; ${CIEL} void main() {
                    gl_FragColor = vec4(ciel(normalize(vD)), 1.0);
                    #include <tonemapping_fragment>
                    #include <colorspace_fragment>
                }`,
            }),
        );
    }

    /** Un plan de 300 × 300 carreaux (200 sur téléphone, l'écran est petit) : minuscules au centre, de plus en plus grands vers l'horizon. */
    #creerPlan(finesse) {
        const carreaux = TELEPHONE ? 200 : 300;
        const forme = new THREE.PlaneGeometry(2, 2, carreaux, carreaux).rotateX(-Math.PI / 2);
        const points = forme.attributes.position;
        const etirer = (u) => u * finesse + 1200 * u ** 7;
        for (let i = 0; i < points.count; i++) points.setXYZ(i, etirer(points.getX(i)), 0, etirer(points.getZ(i)));
        const plan = new THREE.Mesh(forme, new THREE.ShaderMaterial({
            uniforms: this.uniforms,
            defines: { NB: this.maxNavires },
            vertexShader: VERTEX_MER,
            fragmentShader: FRAGMENT_MER,
        }));
        plan.frustumCulled = false; // les vagues sortent de la boîte calculée par Three.js
        return plan;
    }

    /** Place la zone la plus détaillée de la mer là où on regarde. */
    centrer(x, z) {
        this.plan.position.set(x, 0, z);
    }

    /** À chaque image : l'heure, et les navires (Navire3D) à entourer d'écume. */
    animer(temps, navires = []) {
        this.uniforms.temps.value = temps;
        let i = 0;
        for (const n of navires) {
            if (i === this.maxNavires) break;
            if (!n.demiLongueur || n.porte) continue; // pas encore chargé, ou dans la main du joueur
            const { x, z } = n.position;
            this.uniforms.navires.value[i].set(n.parent.position.x + x, n.parent.position.z + z, n.rotation.y, n.demiLongueur);
            this.uniforms.largeurs.value[i++] = n.demiLargeur;
        }
        this.uniforms.nbNavires.value = i;
    }
}

/**
 * Image de vagues : une somme de 40 ondes (sinus). Les ondes font un nombre ENTIER
 * de tours sur l'image, donc elle se répète sans qu'on voie la jointure.
 */
export function creerTextureVagues(taille = 256) {
    // Petit hasard reproductible : la mer est la même à chaque partie
    let graine = 7;
    const alea = () => (graine = (graine * 16807) % 2147483647) / 2147483647;

    const pentes = new Float32Array(taille * taille * 2);
    // Les sinus sont calculés une fois dans un tableau : 10 fois plus rapide
    const cosinus = Float32Array.from({ length: taille }, (_, i) => Math.cos((i / taille) * Math.PI * 2));
    for (let o = 0; o < 40; o++) {
        const frequence = 2 + alea() * 20;
        const angle = alea() * Math.PI * 2;
        const kx = Math.round(Math.cos(angle) * frequence);
        const ky = Math.round(Math.sin(angle) * frequence);
        const norme = Math.hypot(kx, ky) || 1;
        const phase = Math.floor(alea() * taille);
        const force = 0.42 / Math.sqrt(norme);
        for (let y = 0; y < taille; y++) {
            for (let x = 0; x < taille; x++) {
                const c = cosinus[(((kx * x + ky * y + phase) % taille) + taille) % taille] * force;
                pentes[(y * taille + x) * 2] += (c * kx) / norme;
                pentes[(y * taille + x) * 2 + 1] += (c * ky) / norme;
            }
        }
    }

    const pixels = new Uint8Array(taille * taille * 4);
    for (let i = 0; i < taille * taille; i++) {
        pixels[i * 4] = THREE.MathUtils.clamp(pentes[i * 2] * 127 + 128, 0, 255);
        pixels[i * 4 + 1] = THREE.MathUtils.clamp(pentes[i * 2 + 1] * 127 + 128, 0, 255);
        pixels[i * 4 + 3] = 255;
    }
    const texture = new THREE.DataTexture(pixels, taille, taille);
    texture.wrapS = texture.wrapT = THREE.RepeatWrapping;
    texture.magFilter = THREE.LinearFilter;
    texture.minFilter = THREE.LinearMipmapLinearFilter;
    texture.generateMipmaps = true;
    texture.anisotropy = 8;
    texture.needsUpdate = true;
    return texture;
}
