// Envoyer un PDF par l'application de son choix (WhatsApp, e-mail…) ou l'imprimer, par la fenêtre du téléphone.
import { onBeforeUnmount, onMounted, ref, shallowRef, watch, type Ref, type ShallowRef } from 'vue';

/** Adresse d'un PDF, PDF déjà chargé, ou chargement déjà commencé. */
export type SourcePdf = string | Blob | Promise<Blob>;

/** Récupère un PDF. Une session terminée répond par la page de connexion : c'est un échec. */
export async function chargerPdf(adresse: string, signal?: AbortSignal): Promise<Blob> {
    const reponse = await fetch(adresse, { credentials: 'same-origin', signal });
    if (!reponse.ok || !(reponse.headers.get('Content-Type') ?? '').startsWith('application/pdf')) {
        throw new Error(`PDF non reçu (${reponse.status})`);
    }

    return reponse.blob();
}

function saitPartager(): boolean {
    const essai = new File([''], 'essai.pdf', { type: 'application/pdf' });

    return typeof navigator.canShare === 'function' && navigator.canShare({ files: [essai] });
}

/**
 * Charge le PDF dès l'ouverture de l'écran, si le téléphone sait l'envoyer : Safari refuse le partage quelques
 * secondes après l'appui, trop court sur un réseau lent. Rechargé quand `version` change. Vide en cas d'échec :
 * le PDF se charge alors à l'appui.
 */
export function usePdfPret(adresse: () => string, version: () => number): ShallowRef<Promise<Blob> | null> {
    const pdf = shallowRef<Promise<Blob> | null>(null);
    let arret: AbortController | null = null;

    function charger(): void {
        arret?.abort();
        arret = new AbortController();
        const chargement = chargerPdf(adresse(), arret.signal);
        pdf.value = chargement;
        chargement.catch(() => {
            if (pdf.value === chargement) pdf.value = null;
        });
    }

    onMounted(() => {
        if (!saitPartager()) return;
        charger();
        watch([adresse, version], charger);
    });
    onBeforeUnmount(() => arret?.abort());

    return pdf;
}

/**
 * `partage` : ce téléphone sait envoyer un fichier. `pret` : le PDF est arrivé trop tard pour cet appui, le
 * suivant l'enverra tout de suite.
 */
export function usePartage(): { partage: Ref<boolean>; enCours: Ref<boolean>; erreur: Ref<boolean>; pret: Ref<boolean>; envoyer: (pdf: SourcePdf, fichier: string, titre: string) => Promise<void> } {
    const partage = ref(false);
    const enCours = ref(false);
    const erreur = ref(false);
    const pret = ref(false);
    let garde: { source: SourcePdf; contenu: Blob } | null = null;

    onMounted(() => { partage.value = saitPartager(); });

    async function envoyer(pdf: SourcePdf, fichier: string, titre: string): Promise<void> {
        enCours.value = true;
        erreur.value = false;
        pret.value = false;
        const dejaCharge = pdf instanceof Blob ? pdf : garde?.source === pdf ? garde.contenu : null;
        garde = null;
        let contenu = dejaCharge;
        try {
            contenu ??= await (typeof pdf === 'string' ? chargerPdf(pdf) : pdf);
            await navigator.share({ files: [new File([contenu], fichier, { type: 'application/pdf' })], title: titre });
        } catch (e) {
            const nom = e instanceof DOMException ? e.name : '';
            if (nom === 'NotAllowedError' && dejaCharge === null && contenu !== null) {
                garde = { source: pdf, contenu };
                pret.value = true;
            } else {
                // L'utilisateur a fermé la fenêtre de partage : ce n'est pas une erreur
                erreur.value = nom !== 'AbortError';
            }
        } finally {
            enCours.value = false;
        }
    }

    return { partage, enCours, erreur, pret, envoyer };
}
