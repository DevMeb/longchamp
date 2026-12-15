import { defineConfig } from 'vitest/config';
import vue from '@vitejs/plugin-vue';
import { fileURLToPath } from 'node:url';

// Tests unitaires du front (composables, fonctions pures) : `make test` les lance avant les tests PHP.
// Séparé de vite.config.js : le build n'a pas besoin de Vitest.
export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: { '@': fileURLToPath(new URL('./resources/js', import.meta.url)) },
    },
    test: {
        passWithNoTests: true,
        environment: 'happy-dom',
        include: ['resources/js/**/*.test.ts'],
    },
});
