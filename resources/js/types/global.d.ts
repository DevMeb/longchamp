// Types partagés du front, alignés sur ce que le serveur envoie réellement.
// Toute prop ajoutée côté Laravel (HandleInertiaRequests::share(), un contrôleur) se déclare ici ou
// dans la page : sinon `vue-tsc` (make lint) échoue en l'utilisant.
/// <reference types="vite/client" />
import '@inertiajs/core';

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        // app/Http/Middleware/HandleInertiaRequests.php::share()
        sharedPageProps: {
            site: { name: string };
            flash: { success: string | null; error: string | null };
        };
    }
}
