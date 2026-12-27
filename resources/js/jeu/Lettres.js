/**
 * Des mots géants en 3D, plantés dans la mer. Chaque lettre est un objet à part :
 * elle peut couler ou surgir seule. Une « photo de face » des lettres (le masque) est donnée
 * au shader de la mer, qui s'en sert pour leur reflet, leur ombre et l'écume à leur pied.
 */
import * as THREE from 'three';
import { TTFLoader } from 'three/addons/loaders/TTFLoader.js';
import { Font } from 'three/addons/loaders/FontLoader.js';
import gsap from 'gsap';

export class Lettres {
    /** @param monde { scene, renderer, uniforms } : la scène, et les réglages du shader de la mer */
    constructor(monde, { x = 0, z = -6.5, largeur = 15, hauteurMax = 6, epaisseur = 0.7, couleur = '#f3efe6' } = {}) {
        Object.assign(this, { monde, largeur, hauteurMax, epaisseur });
        this.groupe = new THREE.Group();
        this.groupe.position.set(x, 0, z - epaisseur);
        monde.scene.add(this.groupe);
        this.matiere = new THREE.MeshStandardMaterial({ color: couleur, roughness: 0.6, envMapIntensity: 0.9, emissive: couleur, emissiveIntensity: 0.14 });
        this.blanc = new THREE.MeshBasicMaterial({ color: '#ffffff' });
        const demi = largeur / 2 + 1, haut = hauteurMax + 1;
        this.oeil = new THREE.OrthographicCamera(-demi, demi, haut, 0, 0.1, 30);
        this.oeil.position.set(x, 0, z + 10);
        this.oeil.layers.set(1);
        this.photo = new THREE.WebGLRenderTarget(1024, 512, { generateMipmaps: true, minFilter: THREE.LinearMipmapLinearFilter });
        monde.uniforms.masque.value = this.photo.texture;
        monde.uniforms.lettres.value.set(z, demi, haut, epaisseur);
        monde.uniforms.lettresX.value = x;
        this.actives = [];
    }

    async charger(url) {
        this.font = new Font(await new TTFLoader().loadAsync(url));
    }

    /** Fait couler le mot actuel et surgir les nouvelles lignes ([] = rien). */
    montrer(lignes, vite = false) {
        const d = vite ? 0 : 1;
        if (!this.font) return; // police pas (encore) chargée : la mer reste belle sans le mot
        for (const [i, l] of this.actives.entries()) {
            gsap.to(l.position, { y: -this.hauteurMax - 1, duration: 0.75 * d, delay: i * 0.018 * d, ease: 'power2.in', overwrite: true,
                onComplete: () => { this.groupe.remove(l); l.geometry.dispose(); } });
        }
        const attente = this.actives.length ? 0.45 * d : 0;
        this.actives = this.#composer(lignes);
        for (const [i, l] of this.actives.entries()) {
            const y = l.position.y;
            l.position.y = -this.hauteurMax - 1;
            l.rotation.z = (i % 2 ? 1 : -1) * 0.05;
            gsap.to(l.position, { y, duration: 1.5 * d, delay: attente + i * 0.045 * d, ease: 'expo.out' });
            gsap.to(l.rotation, { z: 0, duration: 1.8 * d, delay: attente + i * 0.045 * d, ease: 'expo.out' });
        }
    }

    /** Pose les lettres sans les animer : c'est l'appelant qui s'en charge (voir anime/Cinematique.js). */
    composer(lignes) {
        return (this.actives = this.#composer(lignes));
    }

    retirer() {
        this.monde.scene.remove(this.groupe);
        this.monde.uniforms.lettres.value.w = 0; // la mer ne les reflète plus
        this.actives.forEach((l) => l.geometry.dispose());
        this.actives = [];
        this.photo.dispose();
    }

    /** Chaque ligne est étirée à la même largeur, comme sur une affiche. */
    #composer(lignes) {
        const { glyphs, resolution } = this.font.data;
        const blocs = lignes.map((texte) => {
            const avance = [...texte].map((c) => (glyphs[c] ?? glyphs['?']).ha / resolution * 0.965);
            const l = avance.reduce((a, b) => a + b, 0);
            return { texte, avance, l, corps: this.largeur / l };
        });
        // TTFLoader compte en points : une capitale fait 0,7 × 100/72 du corps
        const CAP = 0.97, JEU = 0.1; // hauteur d'une capitale, espace entre lignes (en part du corps)
        const total = blocs.reduce((s, b) => s + b.corps * (CAP + JEU), 0);
        const k = Math.min(1, this.hauteurMax / total);
        const lettres = [];
        let y = -0.1;
        for (const b of blocs.reverse()) {
            const corps = b.corps * k;
            let x = (-b.l * corps) / 2;
            [...b.texte].forEach((c, i) => {
                if (c !== ' ') {
                    const geo = new THREE.ExtrudeGeometry(this.font.generateShapes(c, corps), { depth: this.epaisseur, bevelSize: 0.025, bevelThickness: 0.025, bevelSegments: 3, curveSegments: 14 });
                    const m = new THREE.Mesh(geo, this.matiere);
                    m.position.set(x, y, 0);
                    m.castShadow = m.receiveShadow = true;
                    m.layers.enable(1);
                    this.groupe.add(m);
                    lettres.push(m);
                }
                x += b.avance[i] * corps;
            });
            y += corps * (CAP + JEU);
        }
        return lettres;
    }

    /** À chaque image : refaire la photo de face, si une lettre a bougé depuis la dernière. */
    animer() {
        const pose = this.actives.map((l) => `${l.id},${l.position.y.toFixed(3)},${l.rotation.z.toFixed(4)},${l.visible}`).join() + this.groupe.children.map((l) => l.position.y.toFixed(3)).join();
        if (pose === this.pose) return;
        this.pose = pose;
        const { renderer, scene } = this.monde;
        const { autoUpdate, needsUpdate } = renderer.shadowMap;
        renderer.shadowMap.autoUpdate = renderer.shadowMap.needsUpdate = false; // les ombres attendent la vraie image
        scene.overrideMaterial = this.blanc;
        renderer.setRenderTarget(this.photo);
        renderer.setClearColor(0x000000, 1);
        renderer.clear();
        renderer.render(scene, this.oeil);
        renderer.setRenderTarget(null);
        scene.overrideMaterial = null;
        Object.assign(renderer.shadowMap, { autoUpdate, needsUpdate });
    }
}
