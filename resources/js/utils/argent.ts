// Montants reçus du serveur en centimes entiers. Aucun calcul d'argent côté navigateur : affichage seul.
const sansCentimes = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 });
const avecCentimes = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' });

/** « 450 € », « 450,50 € » */
export function euros(cents: number): string {
    return (cents % 100 === 0 ? sansCentimes : avecCentimes).format(cents / 100);
}

/** Valeur d'un champ de saisie : « 450 », « 450,50 », vide si pas de montant */
export function saisie(cents: number | null): string {
    if (cents === null) {
        return '';
    }

    return cents % 100 === 0 ? String(cents / 100) : (cents / 100).toFixed(2).replace('.', ',');
}
