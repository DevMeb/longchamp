// Rendu côté serveur (SSR) : le HTML de chaque page est produit par Node avant d'être envoyé,
// pour les robots qui n'exécutent pas le JavaScript (Bing, réseaux sociaux, IA). Le navigateur
// reprend ensuite ce HTML (hydratation, voir app.ts). Si ce service ne répond pas, Laravel
// renvoie la page sans HTML pré-rendu et le navigateur la construit seul, comme avant.
// En production : service `ssr` de docker-compose.prod.yml (`node bootstrap/ssr/ssr.js`).
// Application sans pages à référencer : scripts/retirer-ssr.sh retire tout le SSR.
import { createSSRApp, h, type DefineComponent } from 'vue';
import { renderToString } from 'vue/server-renderer';
import { createInertiaApp } from '@inertiajs/vue3';
import createServer from '@inertiajs/vue3/server';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

createServer((page) =>
    createInertiaApp({
        page,
        render: renderToString,
        resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
        setup({ App, props, plugin }) {
            return createSSRApp({ render: () => h(App, props) }).use(plugin);
        },
    }),
);
