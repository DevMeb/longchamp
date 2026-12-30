import { mount } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';
import SituationCaf from '@/pages/Hotel/SituationCaf.vue';

vi.mock('@inertiajs/vue3', async () => {
    const { reactive } = await import('vue');

    return { useForm: (champs: object) => reactive({ ...champs, errors: {}, processing: false, put: vi.fn() }) };
});

function monter(cafDette: number) {
    const ecran = mount(SituationCaf, {
        props: { sejour: 1, nom: 'Léa M.', prenom: 'Léa', caf: 'paid_to_hotel', caf_habituel_cents: 35_100, dette: { total_cents: 43_200, caf_cents: cafDette }, prochaine: { texte: '1er janvier' } },
        global: { stubs: { HotelLayout: { template: '<div><slot /></div>' }, LienRetour: true } },
    });
    const [montant, dette] = [ecran.get<HTMLInputElement>('input[name="montant"]'), ecran.get<HTMLInputElement>('input[name="solde_caf"]')];

    return { montant, dette };
}

describe('SituationCaf', () => {
    it('corrige aussi la dette quand elle valait un versement habituel', async () => {
        const { montant, dette } = monter(35_100);
        await montant.setValue('35');
        await montant.setValue('317');
        expect(dette.element.value).toBe('317');
    });

    it('ne touche plus à la dette dès que le patron y écrit un autre montant', async () => {
        const { montant, dette } = monter(35_100);
        await dette.setValue('200');
        await montant.setValue('317');
        expect(dette.element.value).toBe('200');
    });

    it('ne touche pas à une dette d\'un autre montant', async () => {
        const { montant, dette } = monter(10_000);
        await montant.setValue('100');
        await montant.setValue('317');
        expect(dette.element.value).toBe('100');
    });
});
