/**
 * Petites animations des pages, avec GSAP. Il suffit d'un attribut dans la vue Blade :
 *   data-compteur : le nombre écrit dans l'élément défile depuis 0 (« +120 XP », « 63% »)
 *   data-jauge    : la barre se remplit depuis 0 jusqu'à sa largeur
 * Les entrées en fondu des blocs sont en CSS (classe .entree, voir app.css).
 */
import gsap from 'gsap';

const DEPART = 0.35; // secondes : après l'entrée des blocs

export function animerPage() {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    document.querySelectorAll('[data-compteur]').forEach((el) => {
        const texte = el.textContent.trim();
        const nombre = texte.match(/\d+/)?.[0];
        // Un seul nombre à faire défiler : on laisse « 4:07 » ou « 3/5 » tels quels
        if (!nombre || /\d\D+\d/.test(texte)) return;
        const etat = { valeur: 0 };
        gsap.to(etat, {
            valeur: Number(nombre),
            duration: 1.4,
            delay: DEPART,
            ease: 'power3.out',
            onUpdate: () => (el.textContent = texte.replace(nombre, Math.round(etat.valeur))),
            onComplete: () => (el.textContent = texte),
        });
    });

    const jauges = document.querySelectorAll('[data-jauge]');
    if (jauges.length) gsap.from(jauges, { width: 0, duration: 1.4, delay: DEPART, ease: 'power3.out' });
}
