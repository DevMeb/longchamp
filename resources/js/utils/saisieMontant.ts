// Lecture d'un montant tapé, pour annoncer à l'écran ce qui va se passer (avance, total à encaisser).
// Mêmes règles que App\Money\Money::parse, qui seul décide à l'enregistrement.
const MONTANT = /^\s*(\d{1,7}|\d{1,3}(?:[   ]\d{3}){1,2})(?:[.,](\d{1,2}))?[   ]*€?\s*$/;

export function lireMontant(texte: string): number | null {
    const parties = MONTANT.exec(texte);
    if (!parties) {
        return null;
    }

    return Number((parties[1] ?? '').replace(/\D/g, '')) * 100 + Number((parties[2] ?? '').padEnd(2, '0') || 0);
}
