// Police auto-hébergée (Fontsource, servie par Vite) : aucune requête vers Google
import '@fontsource/inter/400.css';
import '@fontsource/inter/600.css';
import '@fontsource/inter/700.css';
import { createSSRApp, h, type DefineComponent } from 'vue';
import { createInertiaApp } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

createInertiaApp({
    resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        // createSSRApp : reprend le HTML rendu par le serveur (ssr.ts) au lieu de le reconstruire ; // @ssr
        // sans HTML pré-rendu (service SSR absent), monte la page normalement. // @ssr
        createSSRApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
});
