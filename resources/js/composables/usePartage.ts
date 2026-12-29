// Envoyer un PDF par l'application de son choix (WhatsApp, e-mail…) ou l'imprimer, par la fenêtre du téléphone.
import { onMounted, ref, type Ref } from 'vue';

/** Récupère un PDF. Une session terminée répond par la page de connexion : c'est un échec. */
export async function chargerPdf(adresse: string): Promise<Blob> {
    const reponse = await fetch(adresse, { credentials: 'same-origin' });
    if (!reponse.ok || !(reponse.headers.get('Content-Type') ?? '').startsWith('application/pdf')) {
        throw new Error(`PDF non reçu (${reponse.status})`);
    }

    return reponse.blob();
}

/** `partage` : ce téléphone sait envoyer un fichier. `envoyer` accepte un PDF déjà chargé. */
export function usePartage(): { partage: Ref<boolean>; enCours: Ref<boolean>; erreur: Ref<boolean>; envoyer: (pdf: Blob | string, fichier: string, titre: string) => Promise<void> } {
    const partage = ref(false);
    const enCours = ref(false);
    const erreur = ref(false);

    onMounted(() => {
        const essai = new File([''], 'essai.pdf', { type: 'application/pdf' });
        partage.value = typeof navigator.canShare === 'function' && navigator.canShare({ files: [essai] });
    });

    async function envoyer(pdf: Blob | string, fichier: string, titre: string): Promise<void> {
        enCours.value = true;
        erreur.value = false;
        try {
            const contenu = typeof pdf === 'string' ? await chargerPdf(pdf) : pdf;
            await navigator.share({ files: [new File([contenu], fichier, { type: 'application/pdf' })], title: titre });
        } catch (e) {
            // L'utilisateur a fermé la fenêtre de partage : ce n'est pas une erreur
            erreur.value = !(e instanceof DOMException && e.name === 'AbortError');
        } finally {
            enCours.value = false;
        }
    }

    return { partage, enCours, erreur, envoyer };
}
