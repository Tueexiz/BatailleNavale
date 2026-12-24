import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import plugin from 'tailwindcss/plugin';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Archivo', ...defaultTheme.fontFamily.sans],
                titre: ['Archivo', ...defaultTheme.fontFamily.sans],
                affiche: ['"Archivo Black"', 'Archivo', ...defaultTheme.fontFamily.sans],
            },
            // Charte graphique : 3 couleurs (blanc cassé, bleu pastel, rose vif) et une encre pour le texte
            colors: {
                blanc: '#f3efe6', // panneaux, textes sur la mer
                bleu: '#a9d3df', // fond des pages
                vif: '#d81b74', // ce qui doit taper dans l'œil : jouer, touché
                encre: '#0b2f3d', // textes
                braise: '#9d0f50', // le vif, foncé : lisible en petit texte sur fond clair
            },
        },
    },

    plugins: [
        forms,
        // couche: → téléphone tenu couché (peu de hauteur)
        plugin(({ addVariant }) => addVariant('couche', '@media (max-width: 1023.98px) and (max-height: 500px) and (orientation: landscape)')),
    ],
};
