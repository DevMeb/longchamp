import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { defineComponent, h, ref } from 'vue';
import { chargerPdf, usePartage, usePdfPret } from '@/composables/usePartage';

function monter(): ReturnType<typeof usePartage> {
    let resultat: ReturnType<typeof usePartage> | null = null;
    mount(defineComponent({ setup() { resultat = usePartage(); return () => h('div'); } }));
    if (resultat === null) throw new Error('composable non monté');

    return resultat;
}

function reponse(type: string, status = 200): Response {
    return new Response('%PDF-', { status, headers: { 'Content-Type': type } });
}

afterEach(() => { vi.unstubAllGlobals(); vi.restoreAllMocks(); });

describe('chargerPdf', () => {
    it('refuse la page de connexion reçue à la place du PDF', async () => {
        vi.stubGlobal('fetch', vi.fn().mockResolvedValue(reponse('text/html; charset=UTF-8')));
        await expect(chargerPdf('/x')).rejects.toThrow();
    });
});

describe('usePartage', () => {
    it('envoie le PDF avec son nom et son titre', async () => {
        const share = vi.fn().mockResolvedValue(undefined);
        vi.stubGlobal('navigator', { canShare: () => true, share });
        const { partage, erreur, envoyer } = monter();
        await flushPromises();
        await envoyer(new Blob(['%PDF-']), 'FACTURE MARTIN.pdf', 'FACTURE MARTIN');

        expect(partage.value).toBe(true);
        expect(erreur.value).toBe(false);
        expect(share.mock.calls[0]?.[0]).toMatchObject({ title: 'FACTURE MARTIN', files: [{ name: 'FACTURE MARTIN.pdf', type: 'application/pdf' }] });
    });

    it('ne signale pas une fenêtre de partage refermée, mais signale une panne', async () => {
        const share = vi.fn().mockRejectedValueOnce(new DOMException('', 'AbortError')).mockRejectedValueOnce(new Error('panne'));
        vi.stubGlobal('navigator', { canShare: () => true, share });
        const { erreur, envoyer } = monter();
        await envoyer(new Blob(['x']), 'a.pdf', 'a');
        expect(erreur.value).toBe(false);
        await envoyer(new Blob(['x']), 'a.pdf', 'a');
        expect(erreur.value).toBe(true);
    });

    it('garde un PDF arrivé trop tard pour Safari : l\'appui suivant l\'envoie sans le recharger', async () => {
        const fetch = vi.fn().mockResolvedValue(reponse('application/pdf'));
        const share = vi.fn().mockRejectedValueOnce(new DOMException('', 'NotAllowedError')).mockResolvedValue(undefined);
        vi.stubGlobal('fetch', fetch);
        vi.stubGlobal('navigator', { canShare: () => true, share });
        const { erreur, pret, envoyer } = monter();
        await envoyer('/f.pdf', 'a.pdf', 'a');
        expect([pret.value, erreur.value]).toEqual([true, false]);
        await envoyer('/f.pdf', 'a.pdf', 'a');
        expect([pret.value, erreur.value]).toEqual([false, false]);
        expect(fetch).toHaveBeenCalledOnce();
        expect(share).toHaveBeenCalledTimes(2);
    });

    it('signale un refus quand le PDF était déjà là', async () => {
        vi.stubGlobal('navigator', { canShare: () => true, share: vi.fn().mockRejectedValue(new DOMException('', 'NotAllowedError')) });
        const { erreur, pret, envoyer } = monter();
        await envoyer(new Blob(['x']), 'a.pdf', 'a');
        expect([pret.value, erreur.value]).toEqual([false, true]);
    });
});

describe('usePdfPret', () => {
    const version = ref(1);
    function preparer() {
        let pdf: ReturnType<typeof usePdfPret> | null = null;
        const ecran = mount(defineComponent({ setup() { pdf = usePdfPret(() => '/f.pdf', () => version.value); return () => h('div'); } }));
        if (pdf === null) throw new Error('composable non monté');

        return { ecran, pdf: pdf as ReturnType<typeof usePdfPret> };
    }

    it('charge le PDF à l\'ouverture, et de nouveau quand la facture est refaite', async () => {
        const fetch = vi.fn().mockImplementation(() => Promise.resolve(reponse('application/pdf')));
        vi.stubGlobal('fetch', fetch);
        vi.stubGlobal('navigator', { canShare: () => true });
        const { ecran, pdf } = preparer();
        const premier = pdf.value;
        expect(await premier).toBeInstanceOf(Blob);
        version.value++;
        await flushPromises();
        expect(fetch).toHaveBeenCalledTimes(2);
        expect(pdf.value).not.toBe(premier);
        ecran.unmount();
        expect(fetch.mock.calls[1]?.[1]?.signal.aborted).toBe(true);
    });

    it('ne charge rien là où le partage n\'existe pas, et laisse réessayer après une panne', async () => {
        const fetch = vi.fn().mockRejectedValue(new Error('réseau'));
        vi.stubGlobal('fetch', fetch);
        vi.stubGlobal('navigator', {});
        preparer();
        expect(fetch).not.toHaveBeenCalled();
        vi.stubGlobal('navigator', { canShare: () => true });
        const { pdf } = preparer();
        await flushPromises();
        expect(pdf.value).toBeNull();
    });
});
