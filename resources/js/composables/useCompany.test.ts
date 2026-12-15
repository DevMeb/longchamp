import { beforeEach, describe, expect, it, vi } from 'vitest';
import { reactive } from 'vue';
import type { Entreprise } from '@/types/global';
import { useCompany } from './useCompany';

// usePage() d'Inertia remplacé par des props réactives que chaque test règle lui-même
const page = reactive<{ props: { company?: Partial<Entreprise> } }>({ props: {} });

vi.mock('@inertiajs/vue3', () => ({ usePage: () => page }));

describe('useCompany', () => {
    beforeEach(() => {
        page.props = {};
    });

    it('renvoie la valeur d’un champ renseigné', () => {
        page.props = { company: { name: 'Boulangerie Martin', siret: '123 456 789 00012' } };

        const { value } = useCompany();

        expect(value('name')).toBe('Boulangerie Martin');
        expect(value('siret')).toBe('123 456 789 00012');
    });

    it('suit un chemin pointé (hébergeur)', () => {
        page.props = { company: { host: { name: 'IONOS SARL', address: '57200 Sarreguemines', phone: null } } };

        expect(useCompany().value('host.name')).toBe('IONOS SARL');
    });

    it('signale « [à compléter] » pour un champ null, vide ou absent', () => {
        page.props = { company: { name: null, address: '', host: { name: 'IONOS SARL', address: null, phone: null } } };

        const { value } = useCompany();

        expect(value('name')).toBe('[à compléter]');
        expect(value('address')).toBe('[à compléter]');
        expect(value('vat')).toBe('[à compléter]');
        expect(value('host.phone')).toBe('[à compléter]');
        expect(value('host.inexistant.profond')).toBe('[à compléter]');
    });

    it('tolère l’absence totale de la prop company', () => {
        const { company, value } = useCompany();

        expect(company.value).toEqual({});
        expect(value('email')).toBe('[à compléter]');
    });

    it('suit les props quand la page change (visite Inertia)', () => {
        page.props = { company: { email: 'ancien@exemple.test' } };
        const { value } = useCompany();
        expect(value('email')).toBe('ancien@exemple.test');

        page.props = { company: { email: 'nouveau@exemple.test' } };

        expect(value('email')).toBe('nouveau@exemple.test');
    });
});
