import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useEnregistrement } from '@/composables/useEnregistrement';

const reponse = (statut: number, corps: object | null = null) => new Response(corps ? JSON.stringify(corps) : null, { status: statut });
const put = (etat: string) => ({ methode: 'PUT' as const, adresse: '/sol', corps: { etat } });

describe('useEnregistrement', () => {
    const reseau = vi.fn<(adresse: string, options?: RequestInit) => Promise<Response>>();
    const corps = (rang: number) => JSON.parse(String(reseau.mock.calls[rang]?.[1]?.body)) as { etat: string };

    beforeEach(() => {
        vi.useFakeTimers();
        reseau.mockReset();
        vi.stubGlobal('fetch', reseau);
        document.cookie = 'XSRF-TOKEN=jeton%3D';
    });
    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    it('envoie une requête à la fois et ne garde que la dernière valeur en attente', async () => {
        let finir: (r: Response) => void = () => {};
        reseau.mockImplementationOnce(() => new Promise((resoudre) => { finir = resoudre; }));
        reseau.mockImplementation(() => Promise.resolve(reponse(204)));
        const { envoyer, etat, heure } = useEnregistrement();

        void envoyer('sol', put('worn'));
        void envoyer('sol', put('damaged'));
        void envoyer('sol', put('broken'));
        await flushPromises();
        expect(reseau).toHaveBeenCalledTimes(1);
        expect(etat.value).toBe('en_cours');

        finir(reponse(204));
        await flushPromises();
        expect(reseau).toHaveBeenCalledTimes(2);
        expect(corps(1).etat).toBe('broken');
        expect(etat.value).toBe('a_jour');
        expect(heure.value).toMatch(/^\d{1,2} h \d{2}$/);
        expect((reseau.mock.calls[0]?.[1]?.headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('jeton=');
    });

    it('réseau coupé : garde le dernier changement et le renvoie au retour du réseau', async () => {
        reseau.mockRejectedValueOnce(new TypeError('Failed to fetch'));
        reseau.mockImplementation(() => Promise.resolve(reponse(204)));
        const { envoyer, etat } = useEnregistrement();

        void envoyer('sol', put('worn'));
        await flushPromises();
        expect(etat.value).toBe('hors_ligne');
        void envoyer('sol', put('broken'));
        window.dispatchEvent(new Event('online'));
        await flushPromises();

        expect(reseau).toHaveBeenCalledTimes(2);
        expect(corps(1).etat).toBe('broken');
        expect(etat.value).toBe('a_jour');
    });

    it('réessaie seul au bout de 5 secondes, aussi quand le serveur est en panne', async () => {
        reseau.mockResolvedValueOnce(reponse(503));
        reseau.mockImplementation(() => Promise.resolve(reponse(204)));
        const { envoyer, etat } = useEnregistrement();

        void envoyer('sol', put('worn'));
        await flushPromises();
        expect(etat.value).toBe('hors_ligne');
        await vi.advanceTimersByTimeAsync(5000);
        expect(etat.value).toBe('a_jour');
    });

    it('session expirée : renouvelle le jeton une fois, sinon prévient et garde la saisie', async () => {
        reseau.mockImplementation((_adresse, options) => Promise.resolve(reponse(options?.method === 'PUT' ? 419 : 200)));
        const { envoyer, etat, reessayer } = useEnregistrement();

        const envoi = envoyer('sol', put('worn'));
        await flushPromises();
        expect(reseau.mock.calls.map((appel) => appel[1]?.method ?? 'GET')).toEqual(['PUT', 'GET', 'PUT']);
        expect(etat.value).toBe('deconnecte');

        reseau.mockImplementation(() => Promise.resolve(reponse(204)));
        reessayer();
        expect((await envoi).ok).toBe(true);
        expect(etat.value).toBe('a_jour');
    });

    it('changement refusé : garde le message, même si la suite passe, jusqu’à ce qu’il soit vu', async () => {
        reseau.mockResolvedValueOnce(reponse(422, { message: 'Pas plus de 20 photos.' }));
        reseau.mockImplementation(() => Promise.resolve(reponse(204)));
        const { envoyer, etat, refus, refusVu, attendre } = useEnregistrement();

        const photo = envoyer('photo', { methode: 'POST', adresse: '/photos', corps: new FormData() });
        void envoyer('sol', put('worn'));
        expect((await photo).ok).toBe(false);
        await attendre();
        expect(reseau).toHaveBeenCalledTimes(2);
        expect(etat.value).toBe('a_jour');
        expect(refus.value).toBe('Pas plus de 20 photos.');
        refusVu();
        expect(refus.value).toBeNull();
    });

    it('n’affiche jamais un message technique', async () => {
        reseau.mockResolvedValueOnce(reponse(404, { message: 'No query results for model [App\\X] 12' }));
        const { envoyer, refus } = useEnregistrement();

        await envoyer('sol', put('worn'));
        expect(refus.value).toBe('Ce changement n\'a pas été enregistré. Réessayez.');
    });

    it('retirer ce qui est déjà retiré est une réussite', async () => {
        reseau.mockResolvedValueOnce(reponse(404, { message: 'Not found' }));
        const { envoyer, refus } = useEnregistrement();

        expect((await envoyer('retirer', { methode: 'DELETE', adresse: '/photos/12' })).ok).toBe(true);
        expect(refus.value).toBeNull();
    });

    it('serveur en panne sur un envoi : abandonne après 3 essais et laisse passer les suivants', async () => {
        reseau.mockImplementation((adresse) => Promise.resolve(reponse(adresse === '/photos' ? 500 : 204)));
        const { envoyer, etat, refus } = useEnregistrement();

        const photo = envoyer('photo', { methode: 'POST', adresse: '/photos', corps: new FormData() });
        const sol = envoyer('sol', put('worn'));
        await vi.advanceTimersByTimeAsync(11_000);
        expect((await photo).ok).toBe(false);
        expect((await sol).ok).toBe(true);
        expect(reseau.mock.calls.filter(([adresse]) => adresse === '/photos')).toHaveLength(3);
        expect(etat.value).toBe('a_jour');
        expect(refus.value).toBe('Ce changement n\'a pas été enregistré. Réessayez.');
    });

    it('rend la réponse du serveur, et attend que tout soit parti', async () => {
        reseau.mockImplementation(() => Promise.resolve(reponse(201, { id: 12 })));
        const { envoyer, attendre } = useEnregistrement();
        const envoi = envoyer('photo', { methode: 'POST', adresse: '/photos', corps: new FormData() });
        let fini = false;
        void attendre().then(() => { fini = true; });
        expect(fini).toBe(false);

        expect((await envoi).donnees).toEqual({ id: 12 });
        await flushPromises();
        expect(fini).toBe(true);
        await attendre();
    });
});
