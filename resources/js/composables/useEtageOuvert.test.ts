import { mount } from '@vue/test-utils';
import { beforeEach, describe, expect, it } from 'vitest';
import { defineComponent, nextTick } from 'vue';
import { useEtageOuvert } from '@/composables/useEtageOuvert';

async function ecran(nom: string) {
    const page = mount(defineComponent({ setup: () => useEtageOuvert(nom), template: '<p>{{ ouvert }}</p>' }));
    await nextTick();
    return page;
}

describe('useEtageOuvert', () => {
    beforeEach(() => localStorage.clear());

    it('est fermé au premier lancement, puis retrouve le dernier étage ouvert', async () => {
        const premier = await ecran('accueil');
        expect(premier.vm.ouvert).toBeNull();
        premier.vm.basculer('1er');
        premier.vm.basculer('2e');
        premier.unmount();

        expect((await ecran('accueil')).vm.ouvert).toBe('2e');
    });

    it('oublie un étage refermé et sépare les écrans', async () => {
        const accueil = await ecran('accueil');
        accueil.vm.basculer('rdc');
        expect((await ecran('chambres')).vm.ouvert).toBeNull();

        accueil.vm.basculer('rdc');
        expect((await ecran('accueil')).vm.ouvert).toBeNull();
    });
});
