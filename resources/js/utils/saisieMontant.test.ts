import { describe, expect, it } from 'vitest';
import { lireMontant } from '@/utils/saisieMontant';

// Mêmes cas que tests/Unit/Money/MoneyTest.php : l'écran et le serveur lisent la même chose
describe('lireMontant', () => {
    it.each([
        ['450', 45_000],
        ['450,5', 45_050],
        ['450.05', 45_005],
        [' 1 250,00 € ', 125_000],
        ['100,10', 10_010],
        ['0', 0],
    ])('lit « %s »', (texte, cents) => expect(lireMontant(texte)).toBe(cents));

    it.each(['', 'abc', '-5', '1.250', '4,505', '12,', '450 euros', '12€50', '4 50', '€450'])('refuse « %s »', (texte) => expect(lireMontant(texte)).toBeNull());
});
