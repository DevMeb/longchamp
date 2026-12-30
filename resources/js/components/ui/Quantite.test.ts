import { mount } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import Quantite from '@/components/ui/Quantite.vue';

describe('Quantite', () => {
    it('ajoute et retire un, sans sortir des limites', async () => {
        const ecran = mount(Quantite, { props: { label: 'Clé', modelValue: 1, max: 2, 'onUpdate:modelValue': (n: number | undefined) => ecran.setProps({ modelValue: n }) } });
        const [moins, plus] = [ecran.get('[aria-label="Clé : un de moins"]'), ecran.get('[aria-label="Clé : un de plus"]')];

        await plus.trigger('click');
        expect(ecran.get('output').text()).toBe('2');
        expect(plus.attributes('disabled')).toBeDefined();
        await moins.trigger('click');
        await moins.trigger('click');
        expect(ecran.get('output').text()).toBe('0');
        expect(moins.attributes('disabled')).toBeDefined();
    });
});
