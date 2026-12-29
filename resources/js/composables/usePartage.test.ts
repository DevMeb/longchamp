import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { defineComponent, h } from 'vue';
import { chargerPdf, usePartage } from '@/composables/usePartage';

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
});
