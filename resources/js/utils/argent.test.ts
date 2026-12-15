import { describe, expect, it } from 'vitest';
import { euros, saisie } from '@/utils/argent';

// Intl met des espaces insécables (étroites ou non) : remplacées pour la comparaison
const lisible = (texte: string) => texte.replace(/\s/g, ' ');

describe('argent', () => {
    it('affiche les centimes seulement quand il y en a', () => {
        expect(lisible(euros(45_000))).toBe('450 €');
        expect(lisible(euros(45_050))).toBe('450,50 €');
        expect(lisible(euros(125_000))).toBe('1 250 €');
    });

    it('prépare la valeur d’un champ de saisie', () => {
        expect(saisie(75_000)).toBe('750');
        expect(saisie(75_005)).toBe('750,05');
        expect(saisie(null)).toBe('');
    });
});
