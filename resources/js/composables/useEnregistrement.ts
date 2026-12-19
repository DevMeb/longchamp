import { onScopeDispose, getCurrentScope, ref } from 'vue';

export interface Requete {
    methode: 'PUT' | 'POST' | 'DELETE';
    adresse: string;
    corps?: object | FormData;
}

export interface Resultat {
    ok: boolean;
    donnees: unknown;
}

export type EtatEnregistrement = 'a_jour' | 'en_cours' | 'hors_ligne' | 'deconnecte';

const DELAI_NOUVEL_ESSAI = 5000;
/** Serveur en panne sur un envoi : au-delà, on passe au suivant. Sans réseau, on réessaie sans limite. */
const ESSAIS_SERVEUR = 3;

/**
 * Enregistre chaque changement dès qu'il est fait, une requête à la fois. Une nouvelle valeur remplace celle qui
 * attend avec la même clé. Sans réseau, rien n'est perdu : l'envoi repart au retour du réseau. Un refus reste
 * affiché (refus) jusqu'à refusVu(), même si la suite s'enregistre.
 */
export function useEnregistrement() {
    const etat = ref<EtatEnregistrement>('a_jour');
    const refus = ref<string | null>(null);
    const heure = ref<string | null>(null);

    const file = new Map<string, { requete: Requete; finir: ((resultat: Resultat) => void)[]; essais: number }>();
    let occupe = false;
    let minuterie: ReturnType<typeof setTimeout> | undefined;
    let enAttente: (() => void)[] = [];

    function envoyer(cle: string, requete: Requete): Promise<Resultat> {
        return new Promise((finir) => {
            const precedente = file.get(cle);
            file.set(cle, { requete, finir: [...(precedente?.finir ?? []), finir], essais: 0 });
            if (etat.value !== 'deconnecte' && etat.value !== 'hors_ligne') {
                void avancer();
            }
        });
    }

    /** Se termine quand tout est parti. */
    function attendre(): Promise<void> {
        return !enRetard() ? Promise.resolve() : new Promise((finir) => { enAttente.push(finir); });
    }

    /** Reste-t-il des changements à envoyer ? */
    function enRetard(): boolean {
        return file.size > 0 || occupe;
    }

    function refusVu(): void {
        refus.value = null;
    }

    function reessayer(): void {
        clearTimeout(minuterie);
        void avancer();
    }

    async function avancer(): Promise<void> {
        if (occupe) return;
        occupe = true;
        while (file.size > 0) {
            const [cle, envoi] = file.entries().next().value!;
            file.delete(cle);
            etat.value = 'en_cours';
            const reponse = await appeler(envoi.requete);
            const statut = reponse?.status ?? 0;

            const essais = envoi.essais + (statut >= 500 ? 1 : 0);
            if (statut === 401 || statut === 419 || statut === 0 || (statut >= 500 && essais < ESSAIS_SERVEUR)) {
                // Remise en tête, sauf si une valeur plus récente est arrivée entre-temps
                const recente = file.get(cle);
                const suite = [...file].filter(([autre]) => autre !== cle);
                file.clear();
                file.set(cle, { requete: recente?.requete ?? envoi.requete, finir: [...envoi.finir, ...(recente?.finir ?? [])], essais: recente ? 0 : essais });
                suite.forEach(([autre, valeur]) => file.set(autre, valeur));
                etat.value = statut === 401 || statut === 419 ? 'deconnecte' : 'hors_ligne';
                if (etat.value === 'hors_ligne') {
                    minuterie = setTimeout(reessayer, DELAI_NOUVEL_ESSAI);
                }
                occupe = false;

                return;
            }

            const donnees: unknown = statut === 204 ? null : await reponse?.json().catch(() => null);
            // Déjà retiré (réponse perdue, autre appareil) : c'est ce qu'on voulait
            const ok = (reponse?.ok ?? false) || (statut === 404 && envoi.requete.methode === 'DELETE');
            etat.value = 'a_jour';
            if (ok) {
                heure.value = maintenant();
            } else {
                refus.value = statut === 422 ? texteRefus(donnees) : REFUS_INCONNU;
            }
            envoi.finir.forEach((finir) => finir({ ok, donnees }));
        }
        occupe = false;
        enAttente.forEach((finir) => finir());
        enAttente = [];
    }

    // Le service worker et les onglets n'y sont pour rien : seul le navigateur dit que le réseau est revenu
    const auRetour = () => { if (etat.value === 'hors_ligne') reessayer(); };
    const avantDeQuitter = (evenement: BeforeUnloadEvent) => { if (enRetard()) evenement.preventDefault(); };
    window.addEventListener('online', auRetour);
    window.addEventListener('beforeunload', avantDeQuitter);
    if (getCurrentScope()) {
        // L'écran fermé, ce qui attend part quand même ; on n'écoute plus une fois la file vide
        onScopeDispose(() => void attendre().then(() => {
            window.removeEventListener('online', auRetour);
            window.removeEventListener('beforeunload', avantDeQuitter);
        }));
    }

    return { etat, refus, refusVu, heure, envoyer, attendre, enRetard, reessayer };
}

/** Réponse du serveur, ou null sans réseau. Jeton périmé : renouvelé une fois en rechargeant la page en arrière-plan. */
async function appeler(requete: Requete): Promise<Response | null> {
    try {
        const reponse = await demander(requete);
        if (reponse.status !== 419) return reponse;
        await fetch(window.location.href, { credentials: 'same-origin' });

        return await demander(requete);
    } catch {
        return null;
    }
}

function demander({ methode, adresse, corps }: Requete): Promise<Response> {
    const jeton = /(?:^|; )XSRF-TOKEN=([^;]*)/.exec(document.cookie)?.[1] ?? '';
    const formulaire = corps instanceof FormData;

    return fetch(adresse, {
        method: methode,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(jeton), ...(formulaire ? {} : { 'Content-Type': 'application/json' }) },
        body: formulaire ? corps : JSON.stringify(corps ?? {}),
    });
}

const REFUS_INCONNU = 'Ce changement n\'a pas été enregistré. Réessayez.';

/** Message écrit pour le patron (règle de l'hôtel, validation). Les autres erreurs ont un texte technique. */
function texteRefus(donnees: unknown): string {
    if (typeof donnees === 'object' && donnees !== null && 'message' in donnees && typeof donnees.message === 'string' && donnees.message !== '') {
        return donnees.message;
    }

    return REFUS_INCONNU;
}

function maintenant(): string {
    const date = new Date();

    return `${date.getHours()} h ${String(date.getMinutes()).padStart(2, '0')}`;
}
