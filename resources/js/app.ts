// Polices auto-hébergées (Fontsource, servies par Vite) : aucune requête vers Google
import '@fontsource/atkinson-hyperlegible/latin-400.css';
import '@fontsource/atkinson-hyperlegible/latin-700.css';
import '@fontsource/atkinson-hyperlegible/latin-ext-400.css';
import '@fontsource/atkinson-hyperlegible/latin-ext-700.css';
import '@fontsource/oswald/latin-500.css';
import '@fontsource/oswald/latin-700.css';
import '@fontsource/oswald/latin-ext-500.css';
import '@fontsource/oswald/latin-ext-700.css';
import { createApp, h, type DefineComponent } from 'vue';
import { createInertiaApp, router } from '@inertiajs/vue3';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';

createInertiaApp({
    title: (titre) => (titre ? `${titre} · Le Longchamp` : 'Le Longchamp'),
    progress: { color: '#D7192A' },
    resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
    setup({ el, App, props, plugin }) {
        createApp({ render: () => h(App, props) })
            .use(plugin)
            .mount(el);
    },
});

// « Retour » ressort la page telle qu'elle était : la fiche d'un locataire ou d'une réservation est relue, sinon l'attestation ou le
// paiement qu'on vient de faire n'y serait pas.
router.on('navigate', (evenement) => {
    if (evenement.detail.type === 'history' && ['Hotel/Locataire', 'Hotel/Reservation'].includes(evenement.detail.page.component)) {
        router.reload();
    }
});

// Application installable : page « hors ligne » seulement pour l'instant, alertes push au lot 2.
// Pas en développement : un service worker gênerait le rechargement à chaud.
if (import.meta.env.PROD && 'serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch((erreur: unknown) => {
            console.warn('Service worker non enregistré', erreur);
        });
    });
}
