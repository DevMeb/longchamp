import { mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import ZoneSignature from '@/components/ui/ZoneSignature.vue';

// happy-dom ne dessine pas : on regarde ce qui est demandé au canvas
const dessin = { clearRect: vi.fn(), beginPath: vi.fn(), moveTo: vi.fn(), lineTo: vi.fn(), stroke: vi.fn(), fillRect: vi.fn() };
let largeur = 300;
let redimensionner: () => void = () => {};

async function signer(zone: ReturnType<typeof mount>) {
    const toile = zone.get('canvas');
    await toile.trigger('pointerdown', { clientX: 30, clientY: 60, pointerId: 1, button: 0 });
    await toile.trigger('pointermove', { clientX: 150, clientY: 90, pointerId: 1 });
    await toile.trigger('pointerup', { pointerId: 1 });
}

describe('ZoneSignature', () => {
    beforeEach(() => {
        largeur = 300;
        // Le composant y pose aussi des réglages (couleur, épaisseur)
        Object.values(dessin).forEach((f) => { if (vi.isMockFunction(f)) f.mockClear(); });
        vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockReturnValue(dessin as unknown as CanvasRenderingContext2D);
        vi.spyOn(HTMLCanvasElement.prototype, 'getBoundingClientRect').mockImplementation(() => new DOMRect(0, 0, largeur, largeur * 0.4));
        vi.stubGlobal('ResizeObserver', class { constructor(rappel: () => void) { redimensionner = rappel; } observe() {} disconnect() {} });
    });
    afterEach(() => {
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    it('est vide au départ, puis signée après un trait', async () => {
        const zone = mount(ZoneSignature, { props: { nom: 'Léa' } });
        expect(await zone.vm.image()).toBeNull();

        await signer(zone);
        expect(zone.emitted('change')?.at(-1)).toEqual([false]);
    });

    it('ne prend pas un doigt posé pour une signature', async () => {
        const zone = mount(ZoneSignature, { props: { nom: 'Léa' } });
        await zone.get('canvas').trigger('pointerdown', { clientX: 30, clientY: 60, pointerId: 1, button: 0 });
        await zone.get('canvas').trigger('pointerup', { pointerId: 1 });

        expect(zone.emitted('change')?.at(-1) ?? [true]).toEqual([true]);
    });

    it('garde le trait quand le téléphone tourne', async () => {
        const zone = mount(ZoneSignature, { props: { nom: 'Léa' } });
        await signer(zone);
        dessin.moveTo.mockClear();

        largeur = 600;
        redimensionner();
        expect(dessin.moveTo).toHaveBeenCalledWith(60, 120);
        expect(zone.emitted('change')?.at(-1)).toEqual([false]);
    });

    it('redevient vide avec « Effacer »', async () => {
        const zone = mount(ZoneSignature, { props: { nom: 'Léa' } });
        await signer(zone);
        zone.vm.effacer();

        expect(zone.emitted('change')?.at(-1)).toEqual([true]);
        expect(await zone.vm.image()).toBeNull();
    });
});
