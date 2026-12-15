import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

// Vite lancé par docker-compose.dev.yml : il écoute sur 0.0.0.0 dans le conteneur, mais le
// navigateur doit charger les scripts et la connexion de rechargement depuis localhost:<port
// publié>. Sans cette adresse, public/hot contiendrait http://0.0.0.0:5173, que les navigateurs
// refusent. Hors Docker (`npm run dev` sur la machine), rien ne change.
const portViteDocker = process.env.DEV_PORT_VITE;
const serveurDocker = portViteDocker
    ? {
          server: {
              origin: `http://localhost:${portViteDocker}`,
              hmr: { host: 'localhost', clientPort: Number(portViteDocker) },
              // Avec `origin`, laravel-vite-plugin n'autoriserait plus que cette origine : la page
              // servie par Laravel (localhost:8000) ne pourrait pas charger les scripts module.
              cors: { origin: /^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/ },
          },
      }
    : {};

export default defineConfig({
    ...serveurDocker,
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            ssr: 'resources/js/ssr.ts', // @ssr
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
    ],
    // @ssr-debut
    // Bundle SSR autonome (vue, @inertiajs/vue3… inclus) : le service ssr n'a besoin que de
    // bootstrap/ssr/, sans node_modules en production
    ssr: {
        noExternal: true,
    },
    // @ssr-fin
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },
});
