// Types partagés du front, alignés sur ce que le serveur envoie réellement.
// Toute prop ajoutée côté Laravel (HandleInertiaRequests::share(), MetaDePage, un contrôleur) se
// déclare ici ou dans la page : sinon `vue-tsc` (make lint) échoue en l'utilisant.
import '@inertiajs/core';

/** Informations légales (config/company.php) ; un champ non renseigné vaut null. */
export interface Entreprise {
    individual_publisher: boolean;
    name: string | null;
    legal_form: string | null;
    capital: string | null;
    address: string | null;
    siret: string | null;
    rcs: string | null;
    vat: string | null;
    publication_director: string | null;
    email: string | null;
    phone: string | null;
    host: {
        name: string | null;
        address: string | null;
        phone: string | null;
    };
}

/** Meta de la page (app/Seo/Pages.php : Pages::meta()). */
export interface MetaPage {
    title: string;
    description: string;
    url: string;
}

/** Message de contact (app/Contact/Models/ContactMessage.php), sérialisé en JSON. */
export interface MessageContact {
    id: number;
    name: string;
    email: string;
    phone: string | null;
    message: string;
    created_at: string;
    updated_at: string;
}

/** Résultat de ->paginate() sérialisé par Laravel (seuls les champs utilisés sont déclarés). */
export interface Pagination<T> {
    data: T[];
    current_page: number;
    last_page: number;
    prev_page_url: string | null;
    next_page_url: string | null;
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        // app/Http/Middleware/HandleInertiaRequests.php::share() et app/Seo/Http/Middleware/MetaDePage.php
        sharedPageProps: {
            // config/site.php : credit vaut null si SITE_CREDIT=false
            site: { name: string; description: string; credit: { nom: string; url: string } | null };
            company: Pick<Entreprise, 'email' | 'phone'>;
            analytics: { enabled: boolean };
            flash: { success: string | null; error: string | null };
            meta: MetaPage;
        };
    }
}
