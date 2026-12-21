/**
 * Prototype : une mer avec de VRAIES vagues (le plan se déforme), et des navires qui les suivent.
 * Secret : la hauteur de l'eau est calculée par la même formule dans le shader (pour dessiner)
 * et en JavaScript (pour savoir comment le navire monte, pique et roule).
 */
import * as THREE from 'three';
import { creerTextureVagues } from '../../resources/js/jeu/Mer.js';
import { poserModele } from '../../resources/js/jeu/Flotte3D.js';

const MAX = 10;
// angle de la vague, longueur (en cases), hauteur
const VAGUES = [[0.5, 9, 0.075], [1.15, 5.6, 0.05], [-0.25, 3.7, 0.03], [2.1, 2.5, 0.016]].map(([a, l, h]) => {
    const k = (Math.PI * 2) / l;
    return { x: Math.cos(a) * k, z: Math.sin(a) * k, h, v: Math.sqrt(k) * 1.25 };
});

/** Hauteur de l'eau au point (x, z). exp(sin - 1) : crêtes pointues, creux larges. */
export function hauteurEau(x, z, t) {
    let y = 0;
    for (const o of VAGUES) y += o.h * (2 * Math.exp(Math.sin(x * o.x + z * o.z - t * o.v) - 1) - 0.93);
    return y;
}

const CIEL = /* glsl */ `
    uniform vec3 soleil;
    vec3 ciel(vec3 d) {
        vec3 c = mix(vec3(0.40, 0.62, 0.70), vec3(0.13, 0.36, 0.56), smoothstep(0.0, 0.65, max(d.y, 0.0)));
        float s = max(dot(normalize(d), soleil), 0.0);
        return c + vec3(1.0, 0.86, 0.66) * (pow(s, 8.0) * 0.22 + pow(s, 400.0) * 2.0);
    }`;

// Découpe la mer et le ciel dans un cadre arrondi (en pixels). Les navires, eux, peuvent en déborder.
const FENETRE = /* glsl */ `
    uniform vec4 fenetre; // centre x, y, demi-largeur, demi-hauteur ; 0 = plein écran
    uniform float rayon;
    bool horsFenetre() {
        if (fenetre.z <= 0.0) return false;
        vec2 q = abs(gl_FragCoord.xy - fenetre.xy) - fenetre.zw + rayon;
        return length(max(q, 0.0)) + min(max(q.x, q.y), 0.0) > rayon;
    }`;

const VERTEX_MER = /* glsl */ `
    uniform float temps;
    uniform vec4 ondes[4];
    varying vec3 vMonde;
    varying vec2 vPente;
    varying float vHaut;
    void main() {
        vec4 m = modelMatrix * vec4(position, 1.0);
        float loin = 1.0 - smoothstep(30.0, 140.0, length(m.xz));
        float y = 0.0; vec2 pente = vec2(0.0);
        for (int i = 0; i < 4; i++) {
            float p = dot(m.xz, ondes[i].xy) - temps * ondes[i].w;
            float e = 2.0 * exp(sin(p) - 1.0);
            y += ondes[i].z * (e - 0.93);
            pente += ondes[i].z * e * cos(p) * ondes[i].xy;
        }
        m.y += y * loin;
        vPente = pente * loin; vHaut = y * loin; vMonde = m.xyz;
        gl_Position = projectionMatrix * viewMatrix * m;
    }`;

const FRAGMENT_MER = /* glsl */ `
    uniform float temps;
    uniform sampler2D vagues;
    uniform vec4 grille;      // x, z du coin, taille, visibilité
    uniform vec2 survol;
    uniform vec3 accent;
    uniform vec4 navires[${MAX}];   // x, z, angle, demi-longueur
    uniform float largeurs[${MAX}];
    uniform sampler2D masque; // silhouette des lettres géantes, vue de face
    uniform vec4 lettres;     // profondeur z de la face avant, demi-largeur, hauteur, épaisseur (0 = pas de lettres)
    varying vec3 vMonde; varying vec2 vPente; varying float vHaut;
    ${FENETRE}
    ${CIEL}
    float lettre(vec3 p, float flou) {
        vec2 uv = vec2(p.x / lettres.y * 0.5 + 0.5, p.y / lettres.z);
        if (uv.x < 0.0 || uv.x > 1.0 || uv.y < 0.0 || uv.y > 1.0) return 0.0;
        return textureLod(masque, uv, flou).r;
    }
    vec2 ride(vec2 p, float e, float a, vec2 v) {
        float c = cos(a), s = sin(a);
        vec2 n = texture2D(vagues, mat2(c, -s, s, c) * p * e + v * temps).xy * 2.0 - 1.0;
        return mat2(c, s, -s, c) * n;
    }
    void main() {
        if (horsFenetre()) discard;
        vec2 p = vMonde.xz;
        vec3 o = cameraPosition - vMonde; float dist = length(o); o /= dist;
        vec2 r = ride(p, 0.11, 1.9, vec2(-0.011, 0.013)) * 0.5 + ride(p, 0.31, 3.7, vec2(0.02, -0.02)) * 0.4
               + ride(p, 0.83, 5.1, vec2(-0.03, 0.04)) * 0.3;
        vec2 pente = vPente * 1.5 + r * 0.2 / (1.0 + dist * 0.03);
        vec3 n = normalize(vec3(-pente.x, 1.0, -pente.y));

        vec3 eau = mix(vec3(0.010, 0.075, 0.125), vec3(0.050, 0.245, 0.315), clamp(0.42 + vHaut * 3.2 + r.x * 0.16, 0.0, 1.0));

        // Ombre, puis écume au ras de chaque coque
        float ombre = 0.0, ecume = 0.0;
        for (int i = 0; i < ${MAX}; i++) {
            if (navires[i].w <= 0.0) continue;
            float c = cos(navires[i].z), s = sin(navires[i].z);
            vec2 d = p - navires[i].xy, ds = d + soleil.xz * 0.3;
            mat2 tour = mat2(c, s, -s, c);
            vec2 q = abs(tour * d) / vec2(navires[i].w, largeurs[i]);
            vec2 qs = abs(tour * ds) / vec2(navires[i].w, largeurs[i] * 1.5);
            float bord = (pow(pow(q.x, 3.0) + pow(q.y, 3.0), 0.3333) - 1.0) * largeurs[i];
            ecume = max(ecume, (1.0 - smoothstep(0.0, 0.13, bord)) * smoothstep(-0.2, 0.5, r.x + r.y + 0.35 - bord * 3.0));
            ombre = max(ombre, 1.0 - smoothstep(0.7, 1.35, pow(pow(qs.x, 3.0) + pow(qs.y, 3.0), 0.3333)));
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

        vec3 reflet = reflect(-o, n); reflet.y = abs(reflet.y);
        float f = 0.02 + 0.62 * pow(1.0 - max(dot(n, o), 0.0), 5.0); // adouci : au large, les vagues cachent une partie du reflet
        vec3 col = mix(eau, ciel(reflet), f * (1.0 - 0.5 * ombre));
        col += vec3(1.0, 0.9, 0.75) * pow(max(dot(reflet, soleil), 0.0), 260.0) * 0.55 * (1.0 - ombre);

        // Reflet des lettres : le rayon réfléchi rencontre-t-il leur façade ?
        if (lettres.w > 0.0) {
            vec3 m = reflect(-o, normalize(mix(n, vec3(0.0, 1.0, 0.0), 0.5)));
            float k = (lettres.x - p.y) / m.z;
            if (k > 0.0) col = mix(col, vec3(0.50, 0.64, 0.67), lettre(vMonde + m * k, 1.0 + k * 0.3) * (0.16 + 0.6 * f));
        }

        // Écume sur les plus hautes crêtes
        ecume = max(ecume, smoothstep(0.12, 0.2, vHaut + (r.x - r.y) * 0.05) * smoothstep(0.1, 0.8, r.x * 0.9 + r.y * 0.7 + 0.25) * 0.5);
        col = mix(col, vec3(0.80, 0.88, 0.88), ecume * 0.85);

        // La grille est peinte DANS l'eau : elle suit les vagues et se brise avec les rides
        vec2 g = p + r * 0.025 - grille.xy;
        if (grille.w > 0.0 && all(greaterThan(g, vec2(-0.05))) && all(lessThan(g, vec2(grille.z + 0.05)))) {
            vec2 l = abs(fract(g + 0.5) - 0.5), w = fwidth(g);
            float trait = 1.0 - min(smoothstep(0.006, 0.006 + w.x * 1.3, l.x), smoothstep(0.006, 0.006 + w.y * 1.3, l.y));
            float bordure = max(max(step(g.x, 0.05), step(grille.z - 0.05, g.x)), max(step(g.y, 0.05), step(grille.z - 0.05, g.y)));
            vec2 c = floor(g);
            if (c == survol) col = mix(col, accent, 0.62);
            col = mix(col, vec3(0.86, 0.93, 0.92), trait * mix(0.17, 0.5, bordure) * grille.w * (0.75 + r.x * 0.4));
        }
        col = mix(col, ciel(normalize(vec3(-o.x, 0.02, -o.z))), smoothstep(40.0, 320.0, dist));
        gl_FragColor = vec4(col, 1.0);
        #include <tonemapping_fragment>
        #include <colorspace_fragment>
    }`;

export class MerVivante {
    /** @param navires [{fichier, x, z, angle}]  @param grille null ou {x, z, taille} */
    constructor(canvas, { navires = [], grille = null, accent = '#e63946', camera, cible, soleil: dirSoleil = [-0.55, 0.62, -0.5], transparent = false, fovPortrait = 62 }) {
        this.calme = matchMedia('(prefers-reduced-motion: reduce)').matches;
        this.renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: transparent, powerPreference: 'high-performance' });
        this.renderer.setPixelRatio(Math.min(devicePixelRatio, 1.5));
        this.renderer.toneMapping = THREE.ACESFilmicToneMapping;
        this.renderer.shadowMap.enabled = true;
        this.scene = new THREE.Scene();
        this.camera = new THREE.PerspectiveCamera(38, 1, 0.1, 3000);
        this.camera.position.set(...camera);
        this.cible = new THREE.Vector3(...cible);
        this.camera.lookAt(this.cible);

        const soleil = new THREE.Vector3(...dirSoleil).normalize();
        this.uniforms = {
            temps: { value: 0 }, soleil: { value: soleil }, vagues: { value: creerTextureVagues() },
            ondes: { value: VAGUES.map((o) => new THREE.Vector4(o.x, o.z, o.h, o.v)) },
            grille: { value: grille ? new THREE.Vector4(grille.x, grille.z, grille.taille, 1) : new THREE.Vector4(0, 0, 0, 0) },
            survol: { value: new THREE.Vector2(-1, -1) }, accent: { value: new THREE.Color(accent) },
            masque: { value: null }, lettres: { value: new THREE.Vector4(0, 1, 1, 0) },
            fenetre: { value: new THREE.Vector4(0, 0, 0, 0) }, rayon: { value: 0 },
            navires: { value: Array.from({ length: MAX }, () => new THREE.Vector4(0, 0, 0, 0)) },
            largeurs: { value: new Array(MAX).fill(1) },
        };
        const ciel = new THREE.Mesh(new THREE.SphereGeometry(1500, 32, 16), new THREE.ShaderMaterial({
            uniforms: this.uniforms, side: THREE.BackSide, depthWrite: false,
            vertexShader: 'varying vec3 vD; void main() { vD = position; gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0); }',
            fragmentShader: `varying vec3 vD; ${FENETRE} ${CIEL} void main() { if (horsFenetre()) discard; gl_FragColor = vec4(ciel(normalize(vD)), 1.0);
                #include <tonemapping_fragment>
                #include <colorspace_fragment>
            }`,
        }));
        const sceneCiel = new THREE.Scene().add(ciel);
        const pmrem = new THREE.PMREMGenerator(this.renderer);
        this.scene.environment = pmrem.fromScene(sceneCiel, 0, 0.1, 3000).texture;
        this.scene.add(ciel);
        const lumiere = new THREE.DirectionalLight(0xfff0dc, 3);
        lumiere.position.copy(soleil).multiplyScalar(30);
        lumiere.castShadow = true;
        lumiere.shadow.mapSize.set(2048, 2048);
        Object.assign(lumiere.shadow.camera, { left: -14, right: 14, top: 14, bottom: -14, far: 70 });
        lumiere.shadow.normalBias = 0.02;
        this.scene.add(lumiere);

        // Plan très fin au centre, de plus en plus large au loin
        const geo = new THREE.PlaneGeometry(2, 2, 300, 300).rotateX(-Math.PI / 2);
        const pos = geo.attributes.position;
        const etirer = (u) => u * 16 + 1200 * u ** 7;
        for (let i = 0; i < pos.count; i++) pos.setXYZ(i, etirer(pos.getX(i)), 0, etirer(pos.getZ(i)));
        const mer = new THREE.Mesh(geo, new THREE.ShaderMaterial({ uniforms: this.uniforms, vertexShader: VERTEX_MER, fragmentShader: FRAGMENT_MER }));
        mer.frustumCulled = false;
        this.scene.add(mer);

        this.navires = navires.map((n, i) => {
            const groupe = new THREE.Group();
            groupe.position.set(n.x, 0, n.z);
            groupe.rotation.y = n.angle ?? 0;
            const corps = new THREE.Group();
            groupe.add(corps);
            this.scene.add(groupe);
            const navire = { ...n, angle: n.angle ?? 0, groupe, corps, demi: 1, largeur: 0.2 };
            navire.pret = poserModele(corps, n.fichier).then((m) => {
                const t = new THREE.Box3().setFromObject(m.clone()).getSize(new THREE.Vector3());
                navire.demi = t.x / 2; navire.largeur = t.z / 2;
                this.uniforms.largeurs.value[i] = navire.largeur;
                navire.charge = true;
            });
            return navire;
        });
        this.pret = Promise.all(this.navires.map((n) => n.pret));

        const taille = () => {
            const { clientWidth: l, clientHeight: h } = canvas;
            this.renderer.setSize(l, h, false);
            this.camera.aspect = l / h;
            this.camera.fov = l < h ? fovPortrait : 38;
            this.camera.updateProjectionMatrix();
        };
        new ResizeObserver(taille).observe(canvas);
        taille();
        const debut = performance.now();
        this.renderer.setAnimationLoop(() => this.image(this.calme ? 4 : (performance.now() - debut) / 1000));
    }

    image(t) {
        this.uniforms.temps.value = t;
        for (const [i, n] of this.navires.entries()) {
            n.groupe.position.set(n.x, 0, n.z);
            n.groupe.rotation.y = n.angle;
            n.groupe.visible = !n.cache;
            this.uniforms.navires.value[i].set(n.x, n.z, n.angle, n.charge && !n.cache ? n.demi : 0);
            const c = Math.cos(n.angle), s = Math.sin(n.angle), L = n.demi * 0.7, l = n.largeur;
            const eau = (a, b) => hauteurEau(n.x + c * a + s * b, n.z - s * a + c * b, t);
            const proue = eau(L, 0), poupe = eau(-L, 0), babord = eau(0, -l), tribord = eau(0, l);
            n.corps.position.y = (proue + poupe + babord + tribord + eau(0, 0)) / 5;
            n.corps.rotation.z = Math.atan2(proue - poupe, 2 * L);              // tangage
            n.corps.rotation.x = -Math.atan2(tribord - babord, 2 * l) * 0.55;   // roulis, adouci
        }
        this.avantImage?.(t);
        this.renderer.render(this.scene, this.camera);
    }

    /** Case sous la souris, ou null. */
    caseSous(e) {
        const r = this.renderer.domElement.getBoundingClientRect();
        const rayon = new THREE.Raycaster();
        rayon.setFromCamera(new THREE.Vector2(((e.clientX - r.left) / r.width) * 2 - 1, 1 - ((e.clientY - r.top) / r.height) * 2), this.camera);
        const p = rayon.ray.intersectPlane(new THREE.Plane(new THREE.Vector3(0, 1, 0), 0), new THREE.Vector3());
        const g = this.uniforms.grille.value;
        const x = p ? Math.floor(p.x - g.x) : -1, y = p ? Math.floor(p.z - g.y) : -1;
        return x >= 0 && y >= 0 && x < g.z && y < g.z ? { x, y } : null;
    }
}
