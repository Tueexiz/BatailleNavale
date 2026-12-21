// Maquettes seulement : node node_modules/vite/bin/vite.js --config docs/maquettes/vite.config.js
import { defineConfig } from 'vite';
import { resolve } from 'node:path';
export default defineConfig({
    root: import.meta.dirname,
    publicDir: resolve(import.meta.dirname, '../../public'),
    optimizeDeps: { exclude: ['three'] }, // sinon le décodeur Draco n'est plus trouvé
    css: { postcss: { plugins: [] } },
    server: { port: 5199, strictPort: true, fs: { allow: [resolve(import.meta.dirname, '../..')] } },
});
