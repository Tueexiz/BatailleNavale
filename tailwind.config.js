import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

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
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
                titre: ['"Russo One"', ...defaultTheme.fontFamily.sans],
            },
            // Charte graphique du projet
            colors: {
                abysse: '#07111f', // fond de page
                coque: '#0f2238', // panneaux
                acier: '#1d3a5c', // bordures
                radar: '#3ee0c5', // couleur d'accent (boutons, liens)
                alerte: '#ff5a4e', // touché / danger
                or: '#f5c24c', // monnaie
            },
        },
    },

    plugins: [forms],
};
