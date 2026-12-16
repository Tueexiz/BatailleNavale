import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    // Three.js pèse ~550 ko : normal pour une lib 3D, on relève le seuil d'avertissement
    build: { chunkSizeWarningLimit: 700 },
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
    ],
});
