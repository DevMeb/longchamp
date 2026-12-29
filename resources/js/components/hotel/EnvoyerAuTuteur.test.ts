import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, describe, expect, it, vi } from 'vitest';
import EnvoyerAuTuteur from '@/components/hotel/EnvoyerAuTuteur.vue';

vi.mock('@inertiajs/vue3', () => ({ Link: { props: ['href'], template: '<a :href="href"><slot /></a>' } }));

const tuteur = { nom: 'UDAF Fictive', adresses: ['a@udaf.test', 'b@udaf.test'], sejour: 7 };
const pdf = new Blob(['%PDF-']);

async function monter(copie: () => Promise<void>, partage = true) {
    const ordre: string[] = [];
    const writeText = vi.fn(() => { ordre.push('copie'); return copie(); });
    const share = vi.fn(async () => { ordre.push('partage'); });
    vi.stubGlobal('navigator', { clipboard: { writeText }, share, ...partage ? { canShare: () => true } : {} });
    const ecran = mount(EnvoyerAuTuteur, { props: { tuteur, pdf, fichier: 'FACTURE MARTIN JANVIER 2027' } });
    await flushPromises();

    return { ecran, writeText, share, ordre };
}
const bouton = (ecran: Awaited<ReturnType<typeof monter>>['ecran'], texte: string) => ecran.findAll('button').find((b) => b.text().includes(texte));

afterEach(() => { vi.unstubAllGlobals(); });

describe('EnvoyerAuTuteur', () => {
    it('copie toutes les adresses, puis ouvre le partage avec le PDF', async () => {
        const { ecran, writeText, share, ordre } = await monter(() => Promise.resolve());
        await bouton(ecran, 'Envoyer au tuteur')?.trigger('click');
        await flushPromises();

        expect(writeText).toHaveBeenCalledWith('a@udaf.test, b@udaf.test');
        expect(share).toHaveBeenCalledOnce();
        expect(ordre).toEqual(['copie', 'partage']);
        expect(ecran.text()).toContain('Adresses copiées.');
    });

    it('n\'ouvre pas le partage si les adresses n\'ont pas été copiées', async () => {
        const { ecran, share } = await monter(() => Promise.reject(new Error('refusé')));
        await bouton(ecran, 'Envoyer au tuteur')?.trigger('click');
        await flushPromises();

        expect(share).not.toHaveBeenCalled();
        expect(ecran.get('[role="alert"]').text()).toContain('pas voulu copier');
    });

    it('laisse copier les adresses là où le partage n\'existe pas', async () => {
        const { ecran, writeText } = await monter(() => Promise.resolve(), false);
        expect(bouton(ecran, 'Envoyer au tuteur')).toBeUndefined();
        await bouton(ecran, 'Copier les adresses')?.trigger('click');
        expect(writeText).toHaveBeenCalledOnce();
    });

    it('propose d\'ajouter une adresse quand il n\'y en a pas', () => {
        const ecran = mount(EnvoyerAuTuteur, { props: { tuteur: { ...tuteur, adresses: [] }, pdf, fichier: 'x' } });
        expect(ecran.get('a').attributes('href')).toBe('/hotel/locataires/7/tuteur');
    });
});
