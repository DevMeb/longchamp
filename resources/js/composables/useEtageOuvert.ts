import { onMounted, ref, type Ref } from 'vue';

/**
 * Étage déplié d'un écran : tout est fermé au premier lancement, puis le téléphone se souvient du
 * dernier étage ouvert. Un seul étage ouvert à la fois. `ecran` sépare la mémoire de chaque écran.
 */
export function useEtageOuvert(ecran: string): { ouvert: Ref<string | null>; basculer: (code: string) => void } {
    const cle = `longchamp.etage.${ecran}`;
    const ouvert = ref<string | null>(null);

    onMounted(() => {
        try {
            ouvert.value = localStorage.getItem(cle);
        } catch {
            // Stockage interdit par le navigateur : tout reste fermé
        }
    });

    function basculer(code: string): void {
        ouvert.value = ouvert.value === code ? null : code;
        try {
            if (ouvert.value === null) {
                localStorage.removeItem(cle);
            } else {
                localStorage.setItem(cle, ouvert.value);
            }
        } catch {
            // Sans mémoire, l'écran fonctionne quand même
        }
    }

    return { ouvert, basculer };
}
