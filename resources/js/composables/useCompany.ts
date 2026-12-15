import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { Entreprise } from '@/types/global';

// Informations légales envoyées par le serveur : la page légale passe tout `config/company.php`,
// les autres pages seulement l'e-mail et le téléphone (prop partagée).
// Un champ vide s'affiche « [à compléter] » pour qu'un oubli se voie avant la mise en ligne.
export function useCompany() {
    const page = usePage<{ company: Partial<Entreprise> }>();
    const company = computed<Partial<Entreprise>>(() => page.props.company ?? {});

    /** Valeur d'un champ, chemin pointé accepté (`host.name`). */
    const value = (key: string): string => {
        const v = key
            .split('.')
            .reduce<unknown>((o, k) => (o !== null && typeof o === 'object' ? (o as Record<string, unknown>)[k] : undefined), company.value);
        return v ? String(v) : '[à compléter]';
    };

    return { company, value };
}
